<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

use DjevelLama\Db;

/** Who notes and their secrets have been revealed to, for those who decide it. Viewer decides what each person sees. */
final class Reveals
{
    /** Stands for everyone in a list of user ids, as 0 stands for the whole party. */
    public const EVERYONE = -1;

    public function __construct(private Db $db)
    {
    }

    /** The classes that give what is hidden, or revealed to some, the party or everyone, its own colour and pattern. */
    public static function look(array $to): string
    {
        return match (true) {
            $to === [] => 'is-hidden',
            in_array(self::EVERYONE, $to, true) => 'is-revealed to-everyone',
            in_array(0, $to, true) => 'is-revealed to-party',
            default => 'is-revealed to-some',
        };
    }

    /** @return array<string,list<int>> secret key, or '' for the note itself => user ids */
    public function of(array $c, array $note): array
    {
        $by = [];
        foreach ($this->db->all('SELECT secret_key FROM {public_reveals} WHERE note_uid = ? AND campaign_id = ?', [$note['uid'], (int) $note['campaign_id']]) as $r) {
            $by[$r['secret_key']][] = self::EVERYONE;
        }
        foreach ($this->db->all('SELECT secret_key, user_id FROM {reveals} WHERE campaign_id = ? AND note_uid = ?', [$c['id'], $note['uid']]) as $r) {
            $by[$r['secret_key']][] = (int) $r['user_id'];
        }
        if (in_array($note['type'], $c['open_types'] ?? [], true)) {
            $by[''] = [0];
        }
        return $by;
    }

    /** @return array<string,list<int>> uid => user ids, for every note that somebody can see */
    public function notes(array $c): array
    {
        $by = [];
        foreach ($this->db->all("SELECT p.note_uid FROM {public_reveals} p JOIN {notes} n ON n.uid = p.note_uid AND COALESCE(n.campaign_id, 0) = p.campaign_id
            WHERE n.world_id = ? AND p.campaign_id IN (0, ?) AND p.secret_key = ''", [$c['world_id'], $c['id']]) as $r) {
            $by[$r['note_uid']][] = self::EVERYONE;
        }
        foreach ($this->db->all("SELECT note_uid, user_id FROM {reveals} WHERE campaign_id = ? AND secret_key = ''", [$c['id']]) as $r) {
            $by[$r['note_uid']][] = (int) $r['user_id'];
        }
        foreach ($c['open_types'] ?? [] as $type) {
            foreach ($this->db->all('SELECT uid FROM {notes} WHERE world_id = ? AND type = ?', [$c['world_id'], $type]) as $r) {
                $by[$r['uid']] = [0];
            }
        }
        return $by;
    }

    /** @param list<int> $to players of this campaign, or 0 for the whole party */
    public function set(array $c, string $uid, string $key, array $to): void
    {
        $this->db->transaction(function () use ($c, $uid, $key, $to): void {
            // Those who could see it already keep the time, so it is not news to them again.
            $since = array_column($this->db->all('SELECT user_id, created_at FROM {reveals} WHERE campaign_id = ? AND note_uid = ? AND secret_key = ?', [$c['id'], $uid, $key]), 'created_at', 'user_id');
            $this->db->run('DELETE FROM {reveals} WHERE campaign_id = ? AND note_uid = ? AND secret_key = ?', [$c['id'], $uid, $key]);
            foreach ($to as $userId) {
                $this->db->run('INSERT INTO {reveals} VALUES (?,?,?,?,?)', [$c['id'], $uid, $key, $userId, $since[$userId] ?? gmdate('Y-m-d H:i:s')]);
            }
        });
    }

    /** Check mayPublish() first. */
    public function setPublic(array $note, string $key, bool $public): void
    {
        if ($public) {
            $this->db->run('INSERT INTO {public_reveals} VALUES (?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE campaign_id = VALUES(campaign_id)', [$note['uid'], $key, (int) $note['campaign_id']]);
        } else {
            $this->db->run('DELETE FROM {public_reveals} WHERE note_uid = ? AND secret_key = ?', [$note['uid'], $key]);
        }
    }

    /** A campaign's game masters decide for its own notes, and those who edit the world for the world's. Rules libraries are never public. */
    public static function mayPublish(array $c, array $note): bool
    {
        return $c['can_edit'] && !$c['is_library'] && ($note['campaign_id'] !== null || $c['edits_world']);
    }

    /** After a note has been given from a campaign to the world. What was public stays so only if the person may decide that. */
    public function movedToWorld(array $c, string $uid): bool
    {
        if ($c['edits_world']) {
            $this->db->run('UPDATE {public_reveals} SET campaign_id = 0 WHERE note_uid = ? AND campaign_id = ?', [$uid, $c['id']]);
            return true;
        }
        $was = $this->db->value("SELECT 1 FROM {public_reveals} WHERE note_uid = ? AND secret_key = ''", [$uid]);
        $this->db->run('DELETE FROM {public_reveals} WHERE note_uid = ?', [$uid]);
        return !$was;
    }

    /** In every campaign and for everyone, so that using the key again never brings back an old reveal. */
    public function forget(string $uid, string $key): void
    {
        $this->db->run('DELETE FROM {reveals} WHERE note_uid = ? AND secret_key = ?', [$uid, $key]);
        $this->db->run('DELETE FROM {public_reveals} WHERE note_uid = ? AND secret_key = ?', [$uid, $key]);
    }
}
