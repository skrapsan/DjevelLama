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
        return $this->db->all("SELECT * FROM {todos} WHERE $where ORDER BY done_at IS NOT NULL, done_at DESC, position, id", [$id]);
    }

    public function add(array $list, string $text): void
    {
        $text = self::text($text);
        [$where, $id] = self::in($list);
        if ((int) $this->db->value("SELECT COUNT(*) FROM {todos} WHERE $where", [$id]) >= self::MOST) {
            throw new NoteException('The list is full. Remove what is done first.');
        }
        $this->db->run('INSERT INTO {todos} (user_id, campaign_id, body, position, created_at) VALUES (?,?,?,?,UTC_TIMESTAMP())', [$list['user_id'] ?? null, $list['campaign_id'] ?? null, $text,
            (int) $this->db->value("SELECT MAX(position) FROM {todos} WHERE $where", [$id]) + 1]);
    }

    public function write(array $list, string $item, string $text): void
    {
        [$where, $id] = self::in($list);
        $this->db->run("UPDATE {todos} SET body = ? WHERE id = ? AND $where", [self::text($text), (int) $item, $id]);
    }

    public function remove(array $list, string $item): void
    {
        [$where, $id] = self::in($list);
        $this->db->run("DELETE FROM {todos} WHERE id = ? AND $where", [(int) $item, $id]);
    }

    /** @param string $to "up", "down", "last", or the one it should come before */
    public function move(array $list, string $item, string $to): void
    {
        [$where, $id] = self::in($list);
        $this->db->transaction(function () use ($where, $id, $item, $to): void {
            $order = array_map(intval(...), array_column($this->db->all("SELECT id FROM {todos} WHERE $where AND done_at IS NULL ORDER BY position, id FOR UPDATE", [$id]), 'id'));
            $from = array_search((int) $item, $order, true);
            if ($from === false) {
                return; // done or removed by someone else
            }
            array_splice($order, $from, 1);
            $at = match ($to) {
                'up' => max(0, $from - 1),
                'down' => $from + 1,
                'last' => count($order),
                default => array_search((int) $to, $order, true),
            };
            array_splice($order, $at === false ? $from : $at, 0, [(int) $item]);
            foreach ($order as $i => $one) {
                $this->db->run('UPDATE {todos} SET position = ? WHERE id = ?', [$i + 1, $one]);
            }
        });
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

    private static function text(string $text): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        return $text !== '' && mb_strlen($text) <= self::LONGEST ? $text : throw new NoteException('Write what to do, in up to ' . self::LONGEST . ' characters.');
    }

    /** @return array{string,int} */
    private static function in(array $list): array
    {
        return isset($list['campaign_id']) ? ['campaign_id = ?', $list['campaign_id']] : ['user_id = ?', $list['user_id']];
    }
}
