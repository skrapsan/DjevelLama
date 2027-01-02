<?php
declare(strict_types=1);

namespace DjevelLama;

use DjevelLama\Notes\Journal;

/** People that someone chose while importing a campaign. They are not members, and see nothing of it, before they say yes. */
final class Offers
{
    public function __construct(private Db $db, private Journal $journal)
    {
    }

    public function add(int $campaignId, int $userId, string $role): void
    {
        $this->db->run('INSERT INTO {offers} (campaign_id, user_id, role, created_at) VALUES (?,?,?,UTC_TIMESTAMP())', [$campaignId, $userId, $role]);
    }

    /** @return list<array> the campaigns that wait for someone's answer, and what is in them in their name */
    public function to(int $userId): array
    {
        return $this->db->all("SELECT c.id, c.slug, c.name, w.slug AS world_slug, w.name AS world_name, o.user_id, o.role,
                (SELECT GROUP_CONCAT(u.username ORDER BY u.username SEPARATOR ', ') FROM {members} m JOIN {users} u ON u.id = m.user_id WHERE m.campaign_id = c.id AND m.role = 'gm') AS gms,
                (SELECT COUNT(*) FROM {comments} x WHERE x.campaign_id = c.id AND x.user_id = o.user_id) AS comments,
                (SELECT COUNT(*) FROM {journal} j WHERE j.campaign_id = c.id AND j.user_id = o.user_id) AS entries
            FROM {offers} o JOIN {campaigns} c ON c.id = o.campaign_id JOIN {worlds} w ON w.id = c.world_id AND w.deleted_at IS NULL WHERE o.user_id = ? ORDER BY c.name, c.id", [$userId]);
    }

    /** @return list<array> those who have not answered yet */
    public function of(int $campaignId): array
    {
        return $this->db->all('SELECT u.id, u.username, u.picture, o.role FROM {offers} o JOIN {users} u ON u.id = o.user_id WHERE o.campaign_id = ? ORDER BY u.username', [$campaignId]);
    }

    public function accept(array $offer): void
    {
        $this->db->transaction(function () use ($offer): void {
            // Only if it has not been withdrawn in the meantime.
            if ($this->db->run('DELETE FROM {offers} WHERE campaign_id = ? AND user_id = ?', [$offer['id'], $offer['user_id']])->rowCount() === 1) {
                $this->db->run('INSERT IGNORE INTO {members} (campaign_id, user_id, role) VALUES (?,?,?)', [$offer['id'], $offer['user_id'], $offer['role']]);
            }
        });
    }

    /** They joined with an invite link instead. */
    public function joined(int $campaignId, int $userId): void
    {
        $this->db->run('DELETE FROM {offers} WHERE campaign_id = ? AND user_id = ?', [$campaignId, $userId]);
    }

    /**
     * Someone said no, or a game master took it back. Nothing the import brought in their name stays.
     *
     * @param array $c campaign row including world_slug
     */
    public function remove(array $c, int $userId): bool
    {
        if ($this->db->run('DELETE FROM {offers} WHERE campaign_id = ? AND user_id = ?', [$c['id'], $userId])->rowCount() !== 1) {
            return false;
        }
        $this->db->run('DELETE FROM {reveals} WHERE campaign_id = ? AND user_id = ?', [$c['id'], $userId]);
        $this->db->run('DELETE FROM {comments} WHERE campaign_id = ? AND user_id = ?', [$c['id'], $userId]);
        foreach ($this->db->all('SELECT * FROM {journal} WHERE campaign_id = ? AND user_id = ?', [$c['id'], $userId]) as $entry) {
            $this->journal->delete($c, $entry);
        }
        return true;
    }
}
