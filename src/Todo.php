<?php
declare(strict_types=1);

namespace DjevelLama;

use DjevelLama\Notes\NoteException;

/** To-do lists: a private one for each person, and one that the game masters of a campaign share. Check who may use a shared one before calling. */
final class Todo
{
    public const LONGEST = 300;
    private const MOST = 300;

    public function __construct(private Db $db)
    {
    }

    /**
     * @param array{user_id?:int,campaign_id?:int} $list which list: one of the two
     * @return list<array> what is left to do in the order it was added, then what is done, latest first
     */
    public function all(array $list): array
    {
        [$where, $id] = self::in($list);
        return $this->db->all("SELECT * FROM {todos} WHERE $where ORDER BY done_at IS NOT NULL, done_at DESC, id", [$id]);
    }

    public function add(array $list, string $text): void
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if ($text === '' || mb_strlen($text) > self::LONGEST) {
            throw new NoteException('Write what to do, in up to ' . self::LONGEST . ' characters.');
        }
        [$where, $id] = self::in($list);
        if ((int) $this->db->value("SELECT COUNT(*) FROM {todos} WHERE $where", [$id]) >= self::MOST) {
            throw new NoteException('The list is full. Remove what is done first.');
        }
        $this->db->run('INSERT INTO {todos} (user_id, campaign_id, body, created_at) VALUES (?,?,?,UTC_TIMESTAMP())', [$list['user_id'] ?? null, $list['campaign_id'] ?? null, $text]);
    }

    public function mark(array $list, string $item, bool $done): void
    {
        [$where, $id] = self::in($list);
        $this->db->run('UPDATE {todos} SET done_at = ' . ($done ? 'COALESCE(done_at, UTC_TIMESTAMP())' : 'NULL') . " WHERE id = ? AND $where", [(int) $item, $id]);
    }

    /** Removes what is done. */
    public function clear(array $list): void
    {
        [$where, $id] = self::in($list);
        $this->db->run("DELETE FROM {todos} WHERE $where AND done_at IS NOT NULL", [$id]);
    }

    /** @return array{string,int} */
    private static function in(array $list): array
    {
        return isset($list['campaign_id']) ? ['campaign_id = ?', $list['campaign_id']] : ['user_id = ?', $list['user_id']];
    }
}
