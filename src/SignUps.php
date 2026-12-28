<?php
declare(strict_types=1);

namespace DjevelLama;

use DjevelLama\Notes\NoteException;

/** Accounts that strangers ask for. The address is confirmed first, and then an administrator decides. */
final class SignUps
{
    private const FRESH = 'confirmed_at IS NULL AND created_at > UTC_TIMESTAMP() - INTERVAL 1 DAY';

    public function __construct(private Db $db, private Settings $settings, private Mailer $mail, private Auth $auth)
    {
    }

    public function isOpen(): bool
    {
        return $this->mail->isOn() && $this->settings->get('sign_up') === 'on';
    }

    /** Sends a link to the address. Only the owner of the address is told if it is in use already. */
    public function ask(string $username, #[\SensitiveParameter] string $password, string $email, string $message): void
    {
        $username = $this->auth->checkUsername($username);
        $hash = Auth::hash($password);
        if (mb_strlen($message) > 500) {
            throw new NoteException('Write at most 500 characters about yourself.');
        }
        if (!$this->auth->allows("mail|$email", 3)) {
            return;
        }
        $owner = $this->db->value('SELECT username FROM {users} WHERE email = ?', [$email]);
        if ($owner !== null) {
            $this->mail->send($email, 'You already have an account',
                "Someone, hopefully you, asked for an account on DjevelLama with this email address.\n\nIt already belongs to the account \"$owner\". Log in with it here, or choose a new password if you have forgotten yours:\n\n" . $this->mail->link('/login') . "\n");
            return;
        }
        if ($this->db->value('SELECT 1 FROM {sign_ups} WHERE email = ? AND confirmed_at IS NOT NULL', [$email])) {
            $this->mail->send($email, 'Your request is waiting',
                "You have already asked for an account on DjevelLama with this email address. An administrator will look at it, and you will get an email when it has been approved.\n");
            return;
        }
        $token = bin2hex(random_bytes(24));
        $this->db->run('DELETE FROM {sign_ups} WHERE confirmed_at IS NULL AND NOT (' . self::FRESH . ')');
        $this->db->run('INSERT INTO {sign_ups} (token_hash, username, password_hash, email, message, created_at) VALUES (?,?,?,?,?,UTC_TIMESTAMP())',
            [hash('sha256', $token), $username, $hash, $email, $message]);
        $link = $this->mail->link("/sign-up/$token");
        $this->mail->send($email, 'Confirm your email address',
            "Someone, hopefully you, asked for the account \"$username\" on DjevelLama. Open this link to confirm your email address:\n\n$link\n\nIt works for 24 hours. After that an administrator looks at your request. If you did not ask for this, ignore this email and nothing happens.\n");
    }

    public function find(string $token): ?array
    {
        return $this->db->one('SELECT * FROM {sign_ups} WHERE token_hash = ? AND ' . self::FRESH, [hash('sha256', $token)]);
    }

    /** Puts the request before the administrators. */
    public function confirm(array $request): void
    {
        $this->db->transaction(function () use ($request): void {
            $this->auth->checkUsername($request['username']);
            $done = $this->db->run('UPDATE {sign_ups} SET confirmed_at = UTC_TIMESTAMP() WHERE id = ? AND ' . self::FRESH, [$request['id']]);
            if ($done->rowCount() !== 1) {
                throw new NoteException('This link has already been used.');
            }
            $this->db->run('DELETE FROM {sign_ups} WHERE email = ? AND id <> ?', [$request['email'], $request['id']]);
        });
        if (!$this->auth->allows('sign-up notice', 10)) {
            return; // the number beside Administration still tells
        }
        $about = $request['message'] === '' ? '' : "\n\nThey write:\n\n" . preg_replace('/^/m', '> ', $request['message']);
        foreach ($this->db->all('SELECT email FROM {users} WHERE is_admin = 1 AND is_active = 1 AND email IS NOT NULL') as $admin) {
            $this->mail->send($admin['email'], 'Someone asks for an account',
                "\"{$request['username']}\" ({$request['email']}) asks for an account on DjevelLama.$about\n\nApprove or decline it here:\n\n" . $this->mail->link('/admin') . "\n");
        }
    }

    /** @return list<array> confirmed requests, oldest first */
    public function waiting(): array
    {
        return $this->db->all('SELECT * FROM {sign_ups} WHERE confirmed_at IS NOT NULL ORDER BY confirmed_at, id');
    }

    /** @return bool whether an email about it was sent */
    public function approve(array $request): bool
    {
        try {
            $this->db->transaction(function () use ($request): void {
                $this->take($request);
                $this->auth->addUser($request['username'], $request['password_hash'], email: $request['email']);
            });
        } catch (\PDOException $e) {
            throw $e->getCode() === '23000' ? new NoteException("Another account already uses {$request['email']} or the name {$request['username']}. Decline this request.") : $e;
        }
        return $this->mail->send($request['email'], 'Your account is ready',
            "Your account \"{$request['username']}\" on DjevelLama has been approved. Log in with the password you chose:\n\n" . $this->mail->link('/login') . "\n");
    }

    /** @return bool whether an email about it was sent */
    public function decline(array $request): bool
    {
        $this->take($request);
        return $this->mail->send($request['email'], 'Your request was declined',
            "An administrator has declined your request for the account \"{$request['username']}\" on DjevelLama. What you wrote has been deleted.\n");
    }

    /** Makes sure that two administrators do not decide on the same request. */
    private function take(array $request): void
    {
        if ($this->db->run('DELETE FROM {sign_ups} WHERE id = ?', [$request['id']])->rowCount() !== 1) {
            throw new NoteException('Someone else has already decided on this request.');
        }
    }
}
