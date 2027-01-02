<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

use DjevelLama\Db;

/**
 * Pictures live beside the notes, in an images folder. A player may open a picture only
 * if some text they can read shows it, so revealing the text also reveals the picture.
 */
final class ImageStore
{
    public const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
    public const FILES = '/\.(jpe?g|png|gif|webp)$/i';

    public function __construct(private Db $db, private WorldFiles $files)
    {
    }

    /** The largest picture this server accepts, in bytes. */
    public static function maxBytes(): int
    {
        return min(32 << 20, self::uploadLimit());
    }

    /** The largest file of any kind. */
    public static function uploadLimit(): int
    {
        $limits = [2 << 30];
        foreach (['upload_max_filesize', 'post_max_size'] as $key) {
            $bytes = ini_parse_quantity((string) ini_get($key));
            if ($bytes > 0) {
                $limits[] = $bytes - ($key === 'post_max_size' ? 10_000 : 0);
            }
        }
        return min($limits);
    }

    /** @return array<string,array> image rows by name key; this campaign's own win over the world's */
    public function all(array $c): array
    {
        return array_column($this->db->all('SELECT * FROM {images} WHERE world_id = ? AND (campaign_id IS NULL OR campaign_id = ?)
            ORDER BY campaign_id IS NOT NULL, name', [$c['world_id'], $c['id']]), null, 'name_key');
    }

    public function find(array $c, string $uid): ?array
    {
        return array_column($this->all($c), null, 'uid')[$uid] ?? null;
    }

    public function findVisible(array $c, Viewer $v, string $uid): ?array
    {
        $image = $this->find($c, $uid);
        if ($image === null || $v->seesAll) {
            return $image;
        }
        return array_any($this->uses($c, $image), fn ($n) => $v->canSee($n['uid'], $n['secret_path'])) ? $image : null;
    }

    /** @return list<array> notes in this campaign or its world that show the picture */
    public function uses(array $c, array $image): array
    {
        return $this->db->all('SELECT n.uid, n.title, n.type, x.secret_path FROM {note_images} x JOIN {notes} n ON n.id = x.note_id
            WHERE x.name_key = ? AND n.world_id = ? AND (n.campaign_id IS NULL OR n.campaign_id = ?) ORDER BY n.title', [$image['name_key'], $c['world_id'], $c['id']]);
    }

    public function file(array $c, array $image): string
    {
        return $this->files->dir($c) . '/' . $image['path'];
    }

    /** @return string the name to use in ![[name]] */
    public function add(array $c, string $upload, string $clientName, bool $campaignOnly): string
    {
        $info = @getimagesize($upload);
        $ext = self::TYPES[$info['mime'] ?? ''] ?? throw new NoteException('Only JPEG, PNG, GIF and WebP pictures can be added.');
        $data = ImageCleaner::clean((string) file_get_contents($upload), $info['mime']);
        // No inner dots: some web servers would run picture.php.jpg as a program.
        $base = WorldFiles::name(str_replace('.', ' ', preg_replace('/\.\w{2,5}$/', '', $clientName)), 120);
        return $this->files->locked($c, function () use ($c, $info, $ext, $data, $base, $campaignOnly): string {
            // Unique in the whole world, so a picture can move from a campaign to the world later.
            for ($i = 1, $name = "$base.$ext"; $this->db->value('SELECT 1 FROM {images} WHERE world_id = ? AND name_key = ?', [$c['world_id'], WikiLinks::key($name)]); $name = "$base " . ++$i . ".$ext");
            $path = ($campaignOnly ? "campaigns/{$c['slug']}/" : '') . "images/$name";
            if (file_exists($this->files->dir($c) . "/$path")) {
                throw new NoteException("A file called “{$name}” is already in the data folder. Rebuild the index from the campaign settings, or rename your picture.");
            }
            WorldFiles::write($this->files->dir($c) . "/$path", $data);
            $this->index((int) $c['world_id'], $campaignOnly ? (int) $c['id'] : null, $path, $info);
            return $name;
        });
    }

    /** Gives another world, or a campaign in it, a copy of a picture. @return string the name there */
    public function copy(array $from, array $image, array $to, bool $campaignOnly): string
    {
        $file = $this->file($from, $image);
        $there = $this->all($to)[$image['name_key']] ?? null;
        if ($there !== null && @sha1_file($this->file($to, $there)) === sha1_file($file)) {
            return $there['name'];
        }
        return $this->add($to, $file, $image['name'], $campaignOnly);
    }

    public function delete(array $c, array $image): void
    {
        $this->files->locked($c, function () use ($c, $image): void {
            WorldFiles::trash($this->files->dir($c), $image['path']);
            $this->db->run('DELETE FROM {images} WHERE id = ?', [$image['id']]);
        });
    }

    /**
     * Puts a picture from the trash back in its folder.
     *
     * @param array $item from Trash
     * @return string its name, with a number if another picture has taken the old one
     */
    public function restore(array $c, array $item): string
    {
        return $this->files->locked($c, function () use ($c, $item): string {
            $info = @getimagesize($item['file']) ?: throw new NoteException('This is no longer in the trash.');
            $dir = $this->files->dir($c);
            ['filename' => $base, 'extension' => $ext] = pathinfo($item['title']);
            for ($i = 1, $name = $item['title']; file_exists("$dir/{$item['folder']}$name")
                || $this->db->value('SELECT 1 FROM {images} WHERE world_id = ? AND name_key = ?', [$c['world_id'], WikiLinks::key($name)]); $name = "$base " . ++$i . ".$ext");
            WorldFiles::ensureDir("$dir/{$item['folder']}");
            rename($item['file'], "$dir/{$item['folder']}$name");
            $this->index((int) $c['world_id'], str_starts_with($item['folder'], 'campaigns/') ? (int) $c['id'] : null, $item['folder'] . $name, $info);
            WorldFiles::removeFolder(dirname($item['file']), $item['file']);
            return $name;
        });
    }

    /** Pictures used by a note the whole world shares must be there for its other campaigns too. The caller holds the lock. */
    public function shareWithWorld(array $c, array $nameKeys): void
    {
        $images = $this->all($c);
        foreach ($nameKeys as $key) {
            $image = $images[$key] ?? null;
            if ($image === null || $image['campaign_id'] === null) {
                continue;
            }
            $dir = $this->files->dir($c);
            $path = 'images/' . basename($image['path']);
            WorldFiles::ensureDir("$dir/images");
            if (!file_exists("$dir/$path") && rename("$dir/{$image['path']}", "$dir/$path")) {
                $this->db->run('UPDATE {images} SET campaign_id = NULL, path = ? WHERE id = ?', [$path, $image['id']]);
            }
        }
    }

    /**
     * Rebuilds the index from the files, wherever in the world's folder they are. The caller holds the lock.
     *
     * @param array<string,int> $campaigns ids by slug
     */
    public function scan(array $c, array $campaigns): array
    {
        $warnings = [];
        $dir = $this->files->dir($c);
        $worldId = (int) $c['world_id'];
        $known = array_column($this->db->all('SELECT uid, path FROM {images} WHERE world_id = ?', [$worldId]), 'uid', 'path');
        $this->db->run('DELETE FROM {images} WHERE world_id = ?', [$worldId]);
        foreach ($this->files->find($dir, self::FILES) as $path) {
            if (!WorldFiles::isIndexable($path)) {
                $warnings[] = mb_scrub($path) . ' was skipped. Give the file or its folder a shorter name, written in UTF-8.';
                continue;
            }
            if (!is_readable("$dir/$path")) {
                $warnings[] = "$path was skipped. The server may not read the file. Check its permissions.";
                continue;
            }
            $info = @getimagesize("$dir/$path");
            $parts = explode('/', $path);
            $campaignId = $parts[0] === 'campaigns' ? ($campaigns[$parts[1]] ?? false) : null;
            if ($campaignId !== false && isset(self::TYPES[$info['mime'] ?? ''])) {
                $this->index($worldId, $campaignId, $path, $info, $known[$path] ?? null);
            }
        }
        return $warnings;
    }

    private function index(int $worldId, ?int $campaignId, string $path, array $info, ?string $uid = null): void
    {
        $name = mb_substr(basename($path), 0, 160);
        $this->db->run('INSERT INTO {images} (uid, world_id, campaign_id, name, name_key, path, mime, width, height) VALUES (?,?,?,?,?,?,?,?,?)',
            [$uid ?? bin2hex(random_bytes(6)), $worldId, $campaignId, $name, WikiLinks::key($name), $path, $info['mime'], $info[0], $info[1]]);
    }
}
