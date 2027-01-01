<?php
declare(strict_types=1);

namespace DjevelLama;

use DjevelLama\Notes\NoteException;

/** Comments under notes, and each player's conversation with the game masters. Check who may read and write before calling. */
final class Talk
{
    private const LONGEST = 5000;

    public function __construct(private Db $db)
    {
    }

    /** @return list<array> */
    public function comments(array $c, string $noteUid): array
    {
        return $this->db->all('SELECT x.*, u.username, u.picture FROM {comments} x JOIN {users} u ON u.id = x.user_id WHERE x.campaign_id = ? AND x.note_uid = ? ORDER BY x.id', [$c['id'], $noteUid]);
    }

    public function comment(array $c, string $noteUid, int $userId, string $body): void
    {
        $this->db->run('INSERT INTO {comments} (campaign_id, note_uid, user_id, body, created_at) VALUES (?,?,?,?,UTC_TIMESTAMP())', [$c['id'], $noteUid, $userId, self::text($body)]);
    }

    public function editComment(array $comment, string $body): void
    {
        $this->db->run('UPDATE {comments} SET body = ?, edited_at = UTC_TIMESTAMP() WHERE id = ?', [self::text($body), $comment['id']]);
    }

    public function deleteComment(array $comment): void
    {
        $this->db->run('DELETE FROM {comments} WHERE id = ?', [$comment['id']]);
    }

    /** @return list<array> the players, and others who have written to the game masters before, with how many messages $userId has not read */
    public function conversations(array $c, int $userId): array
    {
        return $this->db->all("SELECT u.id, u.username, u.picture, MAX(x.created_at) AS latest, COALESCE(SUM(x.id > COALESCE(r.last_id, 0) AND x.user_id <> ?), 0) AS unread FROM {users} u
            LEFT JOIN {members} m ON m.user_id = u.id AND m.campaign_id = ? LEFT JOIN {messages} x ON x.player_id = u.id AND x.campaign_id = ?
            LEFT JOIN {message_reads} r ON r.campaign_id = x.campaign_id AND r.player_id = u.id AND r.user_id = ?
            WHERE m.role = 'player' OR x.id IS NOT NULL GROUP BY u.id, u.username, u.picture ORDER BY latest DESC, u.username", [$userId, $c['id'], $c['id'], $userId]);
    }

    /** @return list<array> */
    public function messages(array $c, int $playerId): array
    {
        return $this->db->all('SELECT x.*, u.username, u.picture FROM {messages} x JOIN {users} u ON u.id = x.user_id WHERE x.campaign_id = ? AND x.player_id = ? ORDER BY x.id', [$c['id'], $playerId]);
    }

    public function write(array $c, int $playerId, int $userId, string $body): void
    {
        $this->db->run('INSERT INTO {messages} (campaign_id, player_id, user_id, body, created_at) VALUES (?,?,?,?,UTC_TIMESTAMP())', [$c['id'], $playerId, $userId, self::text($body)]);
    }

    public function hasRead(array $c, int $playerId, int $userId, int $lastId): void
    {
        $this->db->run('INSERT INTO {message_reads} VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE last_id = GREATEST(last_id, VALUES(last_id))', [$c['id'], $playerId, $userId, $lastId]);
    }

    /** How many messages someone has not read, in all conversations for a game master and in their own for a player. */
    public function unread(array $c, int $userId): int
    {
        if (!$c['is_gm'] && $c['role'] !== 'player') {
            return 0;
        }
        return (int) $this->db->value('SELECT COUNT(*) FROM {messages} x LEFT JOIN {message_reads} r ON r.campaign_id = x.campaign_id AND r.player_id = x.player_id AND r.user_id = ?
            WHERE x.campaign_id = ? AND x.user_id <> ? AND x.id > COALESCE(r.last_id, 0)' . ($c['is_gm'] ? '' : ' AND x.player_id = ?'), [$userId, $c['id'], $userId, ...$c['is_gm'] ? [] : [$userId]]);
    }

    private static function text(string $body): string
    {
        $body = trim(str_replace("\r\n", "\n", $body));
        if ($body === '' || !mb_check_encoding($body, 'UTF-8') || mb_strlen($body) > self::LONGEST) {
            throw new NoteException($body === '' ? 'Write something first.' : 'This is too long. Use up to ' . number_format(self::LONGEST) . ' characters.');
        }
        return $body;
    }
}
