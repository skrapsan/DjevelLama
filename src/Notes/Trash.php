<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

use DjevelLama\Db;

/**
 * Deleted notes and pictures, kept in the .trash folder of their world. A game master sees
 * what belonged to the world or to their own campaign, but never another campaign's things.
 */
final class Trash
{
    public function __construct(private Db $db, private WorldFiles $files, private NoteStore $notes)
    {
    }

    /**
     * @return array<string,array{id:string,file:string,folder:string,known:bool,title:string,type:?string,uid:string,time:\DateTimeImmutable,children:array<string,?int>}>
     *     by id, newest first. The type is null for a picture. `known` tells whether its old folder is known.
     */
    public function all(array $c, int $userId): array
    {
        $dir = $this->files->dir($c) . '/.trash';
        $home = "campaigns/{$c['slug']}/";
        $items = [];
        $seesOld = null;
        foreach (is_dir($dir) ? scandir($dir, SCANDIR_SORT_DESCENDING) : [] as $name) {
            $time = \DateTimeImmutable::createFromFormat('!Ymd-His', substr($name, 0, 15), new \DateTimeZone('UTC'));
            if (!$time) {
                continue;
            }
            if (is_file("$dir/$name")) {
                // Deleted before the trash remembered where things came from. It may be a secret of any campaign in the world.
                $seesOld ??= !$c['is_world'] && !$this->db->value("SELECT 1 FROM {campaigns} c LEFT JOIN {members} m ON m.campaign_id = c.id AND m.user_id = ? AND m.role IN ('gm','cogm')
                    WHERE c.world_id = ? AND m.user_id IS NULL LIMIT 1", [$userId, $c['world_id']]);
                $item = $seesOld ? $this->item("$dir/$name", substr($name, 16), null, $home) : null;
                $id = substr($name, 0, 15) . '-' . substr(sha1($name), 0, 8);
                $children = [];
            } else {
                $info = json_decode((string) @file_get_contents("$dir/$name/info.json"), true);
                $path = is_string($info['path'] ?? null) ? $info['path'] : '';
                // Templates and other hidden folders are not shown, nor another campaign's files.
                if ($path === '' || preg_match('#(^|/)\.#', $path) || (str_starts_with($path, 'campaigns/') && !str_starts_with($path, $home))) {
                    continue;
                }
                $item = $this->item("$dir/$name/" . basename($path), basename($path), str_contains($path, '/') ? dirname($path) . '/' : '', $home);
                $id = $name;
                $children = array_filter(is_array($info['children'] ?? null) ? $info['children'] : [], fn ($o) => $o === null || is_int($o));
            }
            if ($item !== null && preg_match('/^[\da-f-]{24}$/D', $id)) {
                $items[$id] = ['id' => $id, 'time' => $time, 'children' => $children] + $item;
            }
        }
        return $items;
    }

    public function remove(array $c, array $item): void
    {
        $this->files->locked($c, function () use ($c, $item): void {
            WorldFiles::removeFolder(dirname($item['file']), $item['file']);
            if ($item['type'] !== null) {
                $this->notes->forget($c, $item['uid']);
            }
        });
    }

    /** @param ?string $folder null if nobody knows where the file was */
    private function item(string $file, string $name, ?string $folder, string $home): ?array
    {
        if (!is_file($file)) {
            return null;
        }
        if (preg_match(ImageStore::FILES, $name)) {
            return ['file' => $file, 'folder' => $folder ?? $home . 'images/', 'known' => $folder !== null, 'title' => $name, 'type' => null, 'uid' => ''];
        }
        if (!str_ends_with($name, '.md')) {
            return null;
        }
        try {
            $meta = Document::parse((string) file_get_contents($file))->meta;
        } catch (NoteException) {
            $meta = ['id' => '']; // restoring it explains what is wrong
        }
        if ($folder === null && !isset($meta['id'])) {
            return null; // a template
        }
        $title = is_string($meta['title'] ?? null) && $meta['title'] !== '' ? $meta['title'] : basename($name, '.md');
        $type = is_string($meta['type'] ?? null) && Types::valid($meta['type']) ? $meta['type'] : Types::fromFolder(basename($folder ?? ''));
        return ['file' => $file, 'folder' => $folder ?? $home . Types::folder($type) . '/', 'known' => $folder !== null, 'title' => $title, 'type' => $type, 'uid' => is_string($meta['id'] ?? null) ? $meta['id'] : ''];
    }
}
