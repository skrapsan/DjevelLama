<?php
declare(strict_types=1);

namespace DjevelLama;

use DjevelLama\Notes\NoteException;

/** Which Google and Discord accounts belong to which account here. */
final class Identities
{
    public function __construct(private Db $db, private EmailLinks $links)
    {
    }

    /** @return ?array the user, also if the account is disabled */
    public function user(array $who): ?array
    {
        return $this->db->one('SELECT u.* FROM {identities} i JOIN {users} u ON u.id = i.user_id WHERE i.provider = ? AND i.subject = ?', [$who['provider'], $who['subject']]);
    }

    /** @return array<string,string> labels by provider */
    public function of(int $userId): array
    {
        return array_column($this->db->all('SELECT provider, label FROM {identities} WHERE user_id = ?', [$userId]), 'label', 'provider');
    }

    public function add(int $userId, array $who): void
    {
        $this->db->run('INSERT INTO {identities} (provider, subject, user_id, label, created_at) VALUES (?,?,?,?,UTC_TIMESTAMP())', [$who['provider'], $who['subject'], $userId, $who['label']]);
    }

    /** Connects it to an account that exists already, and tells the owner. */
    public function connect(array $user, array $who): void
    {
        $name = Providers::NAMES[$who['provider']];
        try {
            $this->add((int) $user['id'], $who);
        } catch (\PDOException $e) {
            throw $e->getCode() === '23000' ? new NoteException("That $name account is connected to another account here, or yours has one already.") : $e;
        }
        $this->links->tellOfChange($user['email'], $user['username'], "can now be opened with the $name account {$who['label']}");
    }

    public function disconnect(array $user, string $provider): void
    {
        $mine = $this->of((int) $user['id']);
        if (!isset($mine[$provider])) {
            return;
        }
        $name = Providers::NAMES[$provider];
        if ($user['password_hash'] === '' && count($mine) === 1) {
            throw new NoteException("Choose a password first. Without $name you would have no way to log in.");
        }
        $this->db->run('DELETE FROM {identities} WHERE user_id = ? AND provider = ?', [$user['id'], $provider]);
        $this->links->tellOfChange($user['email'], $user['username'], "can no longer be opened with $name");
    }
}
