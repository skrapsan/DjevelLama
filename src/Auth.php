<?php
declare(strict_types=1);

namespace DjevelLama;

use DjevelLama\Http\{HttpError, Redirect};
use DjevelLama\Notes\NoteException;

final class Auth
{
    private const MAX_FAILURES = 10;
    private ?array $user = null;

    public function __construct(private Db $db)
    {
        if (isset($_SESSION['user_id'])) {
            $u = $db->one('SELECT * FROM {users} WHERE id = ? AND is_active = 1', [$_SESSION['user_id']]);
            if ($u && (int) $u['auth_version'] === $_SESSION['auth_version']) {
                $this->user = $u;
            }
        }
    }

    public function user(): ?array
    {
        return $this->user;
    }

    public function requireUser(): array
    {
        return $this->user ?? throw new Redirect('/login');
    }

    public function requireAdmin(): array
    {
        $u = $this->requireUser();
        return $u['is_admin'] ? $u : throw App::notFound();
    }

    /** Counts one more attempt, and tells whether there have been few enough in the last 15 minutes. */
    public function allows(string $what, int $max): bool
    {
        $bucket = hash('sha256', $what);
        $this->db->run('DELETE FROM {login_failures} WHERE failed_at < UTC_TIMESTAMP() - INTERVAL 15 MINUTE');
        if ($this->db->value('SELECT COUNT(*) FROM {login_failures} WHERE bucket = ?', [$bucket]) >= $max) {
            return false;
        }
        $this->db->run('INSERT INTO {login_failures} (bucket, failed_at) VALUES (?, UTC_TIMESTAMP())', [$bucket]);
        return true;
    }

    public function attempt(string $username, #[\SensitiveParameter] string $password): bool
    {
        $buckets = [hash('sha256', 'ip|' . $_SERVER['REMOTE_ADDR']), hash('sha256', 'user|' . mb_strtolower($username) . '|' . $_SERVER['REMOTE_ADDR'])];
        $this->db->run('DELETE FROM {login_failures} WHERE failed_at < UTC_TIMESTAMP() - INTERVAL 15 MINUTE');
        foreach ($buckets as $i => $b) {
            if ($this->db->value('SELECT COUNT(*) FROM {login_failures} WHERE bucket = ?', [$b]) >= self::MAX_FAILURES * ($i === 0 ? 4 : 1)) {
                throw new HttpError(429, 'Too many failed attempts. Wait 15 minutes and try again.');
            }
        }
        // Usernames cannot have an @, so there is no doubt which one was typed.
        $u = $this->db->one('SELECT * FROM {users} WHERE ' . (str_contains($username, '@') ? 'email' : 'username') . ' = ? AND is_active = 1',
            [str_contains($username, '@') ? Mailer::address($username) : $username]);
        $waiting = $u ? null : $this->db->one('SELECT * FROM {sign_ups} WHERE ' . (str_contains($username, '@') ? 'email' : 'username') . ' = ? AND confirmed_at IS NOT NULL',
            [str_contains($username, '@') ? Mailer::address($username) : $username]);
        // Always verify something, and only once, so timing does not show which usernames exist.
        $ok = password_verify($password, ($u ?? $waiting)['password_hash'] ?? '' ?: self::dummyHash());
        if ($ok && $waiting) {
            throw new NoteException('Your account is waiting for an administrator to approve it. You will get an email when it is ready.');
        }
        if (!$u || !$ok) {
            foreach ($buckets as $b) {
                $this->db->run('INSERT INTO {login_failures} (bucket, failed_at) VALUES (?, UTC_TIMESTAMP())', [$b]);
            }
            return false;
        }
        $this->login($u);
        return true;
    }

    public function login(array $u): void
    {
        session_regenerate_id(true);
        $_SESSION = ['csrf' => bin2hex(random_bytes(24)), 'user_id' => (int) $u['id'], 'auth_version' => (int) $u['auth_version'], 'login_at' => time()];
        $this->user = $u;
    }

    /** Before changes to an account: the password, or a fresh login for those who only use Google or Discord. */
    public function mustConfirm(array $user, #[\SensitiveParameter] string $password): void
    {
        if ($user['password_hash'] === '') {
            if (($_SESSION['login_at'] ?? 0) < time() - 15 * 60) {
                throw new NoteException('Nothing was changed. To show that it is you, log out, log in again and try within 15 minutes.');
            }
        } elseif (!password_verify($password, $user['password_hash'])) {
            throw new NoteException('Your password was not right, so nothing was changed.');
        }
    }

    public function createUser(string $username, string $password, bool $admin = false): array
    {
        $username = $this->checkUsername($username);
        return $this->addUser($username, self::hash($password), $admin);
    }

    /** @param string $passwordHash from hash(), or empty for someone who logs in another way */
    public function addUser(string $username, string $passwordHash, bool $admin = false, ?string $email = null): array
    {
        $id = $this->db->insert('INSERT INTO {users} (username, password_hash, is_admin, email, created_at) VALUES (?,?,?,?,UTC_TIMESTAMP())',
            [$username, $passwordHash, (int) $admin, $email]);
        return $this->db->one('SELECT * FROM {users} WHERE id = ?', [$id]);
    }

    /** @return string the name without spaces around it */
    public function checkUsername(string $username): string
    {
        $username = trim($username);
        if (!preg_match('/^[\p{L}\p{N}][\p{L}\p{N} ._-]{1,38}[\p{L}\p{N}]$/u', $username)) {
            throw new NoteException('Usernames need 3 to 40 letters or digits. Spaces, dots, dashes and underscores are fine in the middle.');
        }
        if ($this->db->value('SELECT 1 FROM {users} WHERE username = ? UNION SELECT 1 FROM {sign_ups} WHERE username = ? AND confirmed_at IS NOT NULL', [$username, $username])) {
            throw new NoteException('That username is taken. Choose another.');
        }
        return $username;
    }

    /** Also signs the user out everywhere else. */
    public function setPassword(int $userId, string $password): void
    {
        $this->db->run('UPDATE {users} SET password_hash = ?, auth_version = auth_version + 1 WHERE id = ?', [self::hash($password), $userId]);
        $this->db->run("DELETE FROM {email_links} WHERE user_id = ? AND purpose = 'reset'", [$userId]);
        if ($userId === (int) ($this->user['id'] ?? 0)) {
            $this->login($this->db->one('SELECT * FROM {users} WHERE id = ?', [$userId]));
        }
    }

    public static function hash(#[\SensitiveParameter] string $password): string
    {
        if (mb_strlen($password) < 10 || strlen($password) > 72) {
            throw new NoteException('Passwords need at least 10 characters and at most 72.');
        }
        return password_hash($password, PASSWORD_DEFAULT);
    }

    private static function dummyHash(): string
    {
        return '$2y$12$' . str_repeat('a', 21) . 'e' . str_repeat('b', 31);
    }
}
