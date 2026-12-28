<?php
declare(strict_types=1);

namespace DjevelLama;

use DjevelLama\Notes\NoteException;

/** Confirming an email address, and choosing a new password with a link sent to it. */
final class EmailLinks
{
    public function __construct(private Db $db, private Mailer $mail, private Auth $auth)
    {
    }

    /** Sends a link that adds the address to the account. Never tells whether someone else has it. */
    public function askToConfirm(array $user, string $email): bool
    {
        $owner = $this->db->value('SELECT username FROM {users} WHERE email = ?', [$email]);
        if ($owner !== null) {
            return $this->mail->send($email, 'Your email address is already in use',
                "Someone tried to add this email address to another account on DjevelLama.\n\nIt already belongs to the account \"$owner\", so nothing was changed. If this was you, log in with that account instead:\n\n" . $this->mail->link('/login') . "\n");
        }
        $link = $this->mail->link('/email/' . $this->create($user, 'confirm', $email, 24));
        return $this->mail->send($email, 'Confirm your email address',
            "Open this link to use this email address for the account \"{$user['username']}\" on DjevelLama:\n\n$link\n\nIt works once, for 24 hours. If you did not ask for this, ignore this email and nothing happens.\n");
    }

    /** Sends a link for a new password if an account has this address. */
    public function askToReset(string $email): void
    {
        $user = $this->db->one('SELECT * FROM {users} WHERE email = ? AND is_active = 1', [$email]);
        if ($user) {
            $link = $this->mail->link('/reset/' . $this->create($user, 'reset', $email, 1));
            $this->mail->send($email, 'Choose a new password',
                "Someone, hopefully you, asked for a new password for the account \"{$user['username']}\" on DjevelLama. Open this link to choose one:\n\n$link\n\nIt works once, for one hour. If you did not ask for this, ignore this email. Your password stays as it is.\n");
        }
    }

    /** @return ?array the link with its account, or null if it was used, has expired or never existed */
    public function find(string $purpose, string $token): ?array
    {
        return $this->db->one('SELECT l.*, u.username, u.email AS current_email FROM {email_links} l JOIN {users} u ON u.id = l.user_id
            WHERE l.token_hash = ? AND l.purpose = ? AND l.expires_at > UTC_TIMESTAMP() AND u.is_active = 1', [hash('sha256', $token), $purpose]);
    }

    public function confirm(array $link): void
    {
        try {
            $this->db->transaction(function () use ($link): void {
                $this->use($link);
                $this->db->run('UPDATE {users} SET email = ? WHERE id = ?', [$link['email'], $link['user_id']]);
            });
        } catch (\PDOException $e) {
            throw $e->getCode() === '23000' ? new NoteException('Another account has started using this email address.') : $e;
        }
        if ($link['current_email'] !== null && $link['current_email'] !== $link['email']) {
            $this->tellOfChange($link['current_email'], $link['username'], 'now uses another email address');
        }
    }

    public function reset(array $link, #[\SensitiveParameter] string $password): void
    {
        $this->db->transaction(function () use ($link, $password): void {
            $this->use($link);
            $this->auth->setPassword((int) $link['user_id'], $password);
        });
        $this->tellOfChange($link['email'], $link['username'], 'has a new password');
    }

    public function remove(array $user): void
    {
        $this->db->run('UPDATE {users} SET email = NULL WHERE id = ?', [$user['id']]);
        $this->db->run('DELETE FROM {email_links} WHERE user_id = ?', [$user['id']]);
        $this->tellOfChange($user['email'], $user['username'], 'no longer uses this email address');
    }

    public function tellOfChange(?string $email, string $username, string $what): void
    {
        if ($email !== null && $this->mail->isOn()) {
            $this->mail->send($email, 'Your account was changed', "The account \"$username\" on DjevelLama $what.\n\nIf you did not do this, ask the administrator of the site for help right away.\n\n" . $this->mail->link('/login') . "\n");
        }
    }

    /** Uses up a link, also when it is opened twice at the same moment. The account's other links stop working too. */
    private function use(array $link): void
    {
        if ($this->db->run('DELETE FROM {email_links} WHERE token_hash = ?', [$link['token_hash']])->rowCount() !== 1) {
            throw new NoteException('This link has already been used.');
        }
        $this->db->run('DELETE FROM {email_links} WHERE user_id = ?', [$link['user_id']]);
    }

    private function create(array $user, string $purpose, string $email, int $hours): string
    {
        $token = bin2hex(random_bytes(24));
        $this->db->run('DELETE FROM {email_links} WHERE expires_at < UTC_TIMESTAMP()');
        $this->db->run("INSERT INTO {email_links} (token_hash, user_id, purpose, email, expires_at) VALUES (?,?,?,?, UTC_TIMESTAMP() + INTERVAL $hours HOUR)",
            [hash('sha256', $token), $user['id'], $purpose, $email]);
        return $token;
    }
}
