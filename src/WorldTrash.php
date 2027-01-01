<?php
declare(strict_types=1);

namespace DjevelLama;

use DjevelLama\Notes\WorldFiles;

/** Whole worlds and libraries that their owners have deleted. They wait for a while before they are gone. */
final class WorldTrash
{
    public const DAYS = 30;

    public function __construct(private Db $db, private WorldFiles $files, private string $dataDir)
    {
    }

    /** @return list<array> what someone can bring back, latest first, with the time it goes for good */
    public function of(int $ownerId): array
    {
        return $this->db->all('SELECT w.*, w.deleted_at + INTERVAL ' . self::DAYS . ' DAY AS gone_at, (SELECT COUNT(*) FROM {notes} n WHERE n.world_id = w.id) AS notes, (SELECT COUNT(*) FROM {campaigns} c WHERE c.world_id = w.id) AS campaigns
            FROM {worlds} w WHERE w.owner_id = ? AND w.deleted_at IS NOT NULL ORDER BY w.deleted_at DESC, w.id', [$ownerId]);
    }

    public function delete(int $worldId): void
    {
        $this->db->run('UPDATE {worlds} SET deleted_at = UTC_TIMESTAMP() WHERE id = ? AND deleted_at IS NULL', [$worldId]);
    }

    public function restore(array $w): void
    {
        $this->db->run('UPDATE {worlds} SET deleted_at = NULL WHERE id = ?', [$w['id']]);
    }

    /** Removes those that have waited long enough. */
    public function empty(): void
    {
        foreach ($this->db->all('SELECT * FROM {worlds} WHERE deleted_at < UTC_TIMESTAMP() - INTERVAL ' . self::DAYS . ' DAY') as $w) {
            $this->remove($w);
        }
    }

    /** Deletes a world that is in the trash, with its campaigns, files and pictures. */
    public function remove(array $w): void
    {
        $this->files->locked(['world_slug' => $w['slug']], function () use ($w): void {
            $pictures = $this->db->transaction(function () use ($w): ?array {
                if (!$this->db->value('SELECT 1 FROM {worlds} WHERE id = ? AND deleted_at IS NOT NULL FOR UPDATE', [$w['id']])) {
                    return null; // somebody has just brought it back or removed it
                }
                $pictures = array_column($this->db->all('SELECT picture FROM {worlds} WHERE id = ? UNION SELECT picture FROM {campaigns} WHERE world_id = ?', [$w['id'], $w['id']]), 'picture');
                // These know notes by an id that survives a rebuilt index, so the database does not remove them by itself.
                foreach (['reveals', 'public_reveals', 'comments'] as $table) {
                    $this->db->run("DELETE x FROM {{$table}} x JOIN {notes} n ON n.uid = x.note_uid WHERE n.world_id = ?", [$w['id']]);
                }
                $this->db->run('DELETE FROM {campaigns} WHERE world_id = ?', [$w['id']]);
                $this->db->run('DELETE FROM {worlds} WHERE id = ?', [$w['id']]);
                return $pictures;
            });
            if ($pictures !== null) {
                array_map(fn ($p) => @unlink("{$this->dataDir}/pictures/$p"), array_filter($pictures));
                WorldFiles::removeTree($this->files->dir(['world_slug' => $w['slug']]));
            }
        });
    }
}
