<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

use DjevelLama\Db;

/**
 * Notes live as Markdown files in data/worlds. The database only holds an index of
 * them (names, links, searchable text), which reindex() can rebuild at any time.
 */
final class NoteStore
{
    private const KEEP_REVISIONS = 50;

    public function __construct(private Db $db, private Markdown $markdown, private WorldFiles $files, private ImageStore $images)
    {
    }

    // ---- Reading -------------------------------------------------------

    /** @param array $c campaign row including world_id */
    public function find(array $c, string $uid): ?array
    {
        return $this->db->one('SELECT * FROM {notes} WHERE uid = ? AND world_id = ? AND (campaign_id IS NULL OR campaign_id = ?)', [$uid, $c['world_id'], $c['id']]);
    }

    public function visible(array $c, Viewer $v, ?string $type = null, string $order = 'title', int $limit = 0): array
    {
        $sql = 'SELECT * FROM {notes} WHERE world_id = ? AND (campaign_id IS NULL OR campaign_id = ?)';
        $p = [$c['world_id'], $c['id']];
        if ($type !== null) {
            $sql .= ' AND type = ?';
            $p[] = $type;
        }
        $sql .= $order === 'recent' ? ' ORDER BY updated_at DESC, id DESC' : ' ORDER BY title';
        $rows = array_values(array_filter($this->db->all($sql, $p), fn ($n) => $v->canSee($n['uid'])));
        return $limit > 0 ? array_slice($rows, 0, $limit) : $rows;
    }

    public function tree(array $c, Viewer $v): Tree
    {
        return new Tree($this->visible($c, $v));
    }

    /** @return array{Document,string} the document and a hash of the file */
    public function read(array $c, array $note): array
    {
        $file = $this->files->dir($c) . '/' . $note['path'];
        if (!is_file($file)) {
            throw new NoteException("The file for “{$note['title']}” is missing. A game master can rebuild the index from the campaign settings.");
        }
        $raw = @file_get_contents($file);
        if ($raw === false) {
            throw new NoteException("The server may not read the file for “{$note['title']}”. Check the permissions in data/.");
        }
        return [Document::parse($raw), sha1($raw)];
    }

    /** Maps a note name to a note row, preferring this campaign over the world and titles over aliases. */
    public function names(array $c): array
    {
        $rows = $this->db->all('SELECT x.name_key, n.uid, n.title, n.type, n.campaign_id FROM {note_names} x JOIN {notes} n ON n.id = x.note_id
            WHERE n.world_id = ? AND (n.campaign_id IS NULL OR n.campaign_id = ?)
            ORDER BY x.is_alias DESC, n.campaign_id IS NOT NULL, n.id DESC', [$c['world_id'], $c['id']]);
        return array_column($rows, null, 'name_key');
    }

    /** @return list<array> notes linking here, without links the viewer could not have read */
    public function backlinks(array $c, array $note, Viewer $v): array
    {
        $names = $this->names($c);
        $keys = array_keys(array_filter($names, fn ($n) => $n['uid'] === $note['uid']));
        if (!$keys) {
            return [];
        }
        $out = [];
        foreach ($this->linking($c, $keys, $v) as $r) {
            if ($r['uid'] !== $note['uid']) {
                $out[$r['uid']] = $r;
            }
        }
        return array_values($out);
    }

    /**
     * The maps with a pin for this note that the viewer can see.
     *
     * @param list<array> $backlinks from backlinks(), for the same note and viewer
     * @return list<array> note rows, with the pin's id as `pin`
     */
    public function onMaps(array $c, array $note, Viewer $v, array $backlinks): array
    {
        $maps = array_filter($backlinks, fn ($n) => $n['type'] === 'map');
        $names = $maps ? $this->names($c) : [];
        $out = [];
        foreach ($maps as $map) {
            try {
                [$doc] = $this->read($c, $map);
            } catch (NoteException) {
                continue; // the map's own page explains what is wrong
            }
            $pin = array_find_key(Pins::read($doc->meta), fn ($p, $id) => $p['note'] !== ''
                && ($names[WikiLinks::key($p['note'])]['uid'] ?? null) === $note['uid']
                && (!$p['hidden'] || $v->canSee($map['uid'], $id)));
            if ($pin !== null) {
                $out[] = $map + ['pin' => $pin];
            }
        }
        return $out;
    }

    /** @return list<array> note rows with an excerpt. Text the viewer cannot see never matches. */
    public function search(array $c, Viewer $v, string $query): array
    {
        $words = array_slice(preg_split('/\s+/u', trim($query), -1, PREG_SPLIT_NO_EMPTY), 0, 8);
        if (!$words) {
            return [];
        }
        $sql = 'SELECT n.*, x.body, x.secret_path FROM {note_chunks} x JOIN {notes} n ON n.id = x.note_id
            WHERE n.world_id = ? AND (n.campaign_id IS NULL OR n.campaign_id = ?)';
        $p = [$c['world_id'], $c['id']];
        foreach ($words as $w) {
            $sql .= ' AND x.body LIKE ?';
            $p[] = '%' . addcslashes($w, '\\%_') . '%';
        }
        $out = [];
        foreach ($this->db->all($sql . ' ORDER BY n.title, x.id', $p) as $r) {
            if (!$v->canSee($r['uid'], $r['secret_path']) || isset($out[$r['uid']])) {
                continue;
            }
            $at = mb_stripos($r['body'], $words[0]) ?: 0;
            $start = max(0, $at - 60);
            $r['excerpt'] = ($start > 0 ? '…' : '') . trim(mb_substr($r['body'], $start, 200)) . '…';
            $r['in_title'] = mb_stripos($r['title'], $words[0]) !== false;
            $out[$r['uid']] = $r;
        }
        $out = array_values($out);
        usort($out, fn ($a, $b) => $b['in_title'] <=> $a['in_title']);
        return array_slice($out, 0, 100);
    }

    /**
     * What the viewer can see in the fields of the notes of a type.
     *
     * @return array<string,array<string,array{value:string,number:?float}>> note uid => field key => value
     */
    public function stats(array $c, Viewer $v, string $type): array
    {
        $out = [];
        foreach ($this->db->all('SELECT n.uid, s.field_key, s.value, s.number FROM {note_stats} s JOIN {notes} n ON n.id = s.note_id
            WHERE n.world_id = ? AND (n.campaign_id IS NULL OR n.campaign_id = ?) AND n.type = ?', [$c['world_id'], $c['id'], $type]) as $r) {
            if ($v->canSee($r['uid'], $r['field_key'])) {
                $out[$r['uid']][$r['field_key']] = ['value' => $r['value'], 'number' => $r['number'] === null ? null : (float) $r['number']];
            }
        }
        return $out;
    }

    /** The numbers in the fields of some notes, for game masters. @param list<string> $uids @return array<string,array<string,float>> uid => field key => number */
    public function numbers(array $uids): array
    {
        $out = [];
        if ($uids) {
            foreach ($this->db->all('SELECT n.uid, s.field_key, s.number FROM {note_stats} s JOIN {notes} n ON n.id = s.note_id WHERE s.number IS NOT NULL AND n.uid IN (' . implode(',', array_fill(0, count($uids), '?')) . ')', $uids) as $r) {
                $out[$r['uid']][$r['field_key']] = (float) $r['number'];
            }
        }
        return $out;
    }

    /** @param list<array> $notes rows that the viewer can see @return array<string,list<string>> uid => tags */
    public function tags(array $c, array $notes): array
    {
        $out = [];
        foreach ($notes as $n) {
            if ($n['tags'] === null) {
                // Saved before tags were in the index.
                try {
                    $tags = $this->read($c, $n)[0]->list('tags');
                } catch (NoteException) {
                    continue; // its own page explains what is wrong
                }
                $this->db->run('UPDATE {notes} SET tags = ? WHERE id = ? AND tags IS NULL', [json_encode($tags, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $n['id']]);
            }
            $out[$n['uid']] = $tags ?? json_decode($n['tags'], true) ?: [];
            unset($tags);
        }
        return $out;
    }

    /** Every secret key in a note, for checking reveal requests. */
    public function secretKeys(array $note): array
    {
        $keys = [];
        foreach ($this->db->all('SELECT secret_path FROM {note_chunks} WHERE note_id = ?', [$note['id']]) as $r) {
            foreach (explode('/', $r['secret_path']) as $k) {
                $keys[$k] = true;
            }
        }
        unset($keys[''], $keys[Secrets::UNKEYED]);
        return array_values(array_filter(array_map('strval', array_keys($keys)), fn ($k) => $k[0] !== '~'));
    }

    // ---- Writing -------------------------------------------------------

    /**
     * @param ?array $note null to create
     * @param array{type:string,title:string,scope:string,parent:string,aliases:list<string>,tags:list<string>,properties:array,body:string,image:string,stats?:array} $in  `stats` only has the fields to change
     */
    public function save(array $c, ?array $note, array $in, string $baseHash = ''): string
    {
        $title = trim(preg_replace('/\s+/u', ' ', $in['title']) ?? '');
        if ($title === '' || mb_strlen($title) > 150) {
            throw new NoteException('Give the note a title of 1 to 150 characters.');
        }
        if (preg_match('/[\[\]|#^\/\\\\]/', $title)) {
            throw new NoteException('Titles cannot contain any of these characters, because links use them: [ ] | # ^ / \\');
        }
        if (!Types::valid($in['type'])) {
            throw new NoteException('Choose a type for the note.');
        }
        return $this->files->locked($c, function () use ($c, $note, $in, $title, $baseHash): string {
            $doc = new Document([], '');
            if ($note !== null) {
                [$doc, $hash] = $this->read($c, $note);
                if (!hash_equals($hash, $baseHash)) {
                    throw new NoteException('Someone else changed this note while you were editing. Your text is still below. Copy it, open the note again and merge the two versions.');
                }
            }
            // A world note may not become private to one campaign: others may already use it.
            $campaignId = $in['scope'] === 'campaign' && !$c['is_world'] && ($note === null || $note['campaign_id'] !== null) ? (int) $c['id'] : null;
            if ($this->isTaken($title, $c, $campaignId, $note['uid'] ?? '')) {
                throw new NoteException("There is already a note called “{$title}”. Links need titles to be unique, so choose another.");
            }
            $parent = $this->checkParent($c, $in['parent'], $note, $campaignId);
            $aliases = $in['aliases'];
            if ($note !== null && WikiLinks::key($note['title']) !== WikiLinks::key($title)) {
                $aliases[] = $note['title']; // keeps existing links to the old title working
            }
            $aliases = array_values(array_filter(array_unique($aliases), fn ($a) => WikiLinks::key($a) !== WikiLinks::key($title)));
            $uid = $note['uid'] ?? $this->newUid();
            $doc->meta = array_merge($doc->meta, [
                'id' => $uid, 'title' => $title, 'type' => $in['type'],
                'aliases' => $aliases, 'tags' => $in['tags'], 'properties' => $in['properties'],
            ]);
            if ($parent !== ($note['parent_uid'] ?? null)) {
                unset($doc->meta['order']); // its place was among the old siblings
            }
            if (isset($in['stats'])) {
                $doc->meta['stats'] = Fields::merge($doc->stats(), $in['stats']);
            }
            if ($in['type'] === 'map') {
                $doc->meta['image'] = $in['image'] === '' ? [] : $in['image'];
            }
            if ($in['type'] === 'encounter' && isset($in['opponents'])) {
                $doc->meta['opponents'] = $in['opponents'];
            }
            if (array_key_exists('game_date', $in)) {
                $doc->meta['game_date'] = $in['game_date']?->toArray() ?? [];
                $doc->meta['played'] = $in['played'] ?: [];
            }
            $doc->meta['parent'] = $parent ?? [];
            $doc->meta = array_filter($doc->meta, fn ($v) => $v !== []);
            $doc->body = Secrets::ensureKeys($in['body']);

            $dir = $this->files->dir($c);
            $path = ($campaignId ? "campaigns/{$c['slug']}/" : '') . Types::folder($in['type']) . '/' . WorldFiles::name($title) . '.md';
            $old = $note['path'] ?? null;
            $sameFile = $old !== null && ($old === $path || (is_file("$dir/$path") && fileinode("$dir/$path") === fileinode("$dir/$old")));
            if (!$sameFile && file_exists("$dir/$path")) {
                throw new NoteException('A file with that name already exists in the data folder. Choose another title, or rebuild the index from the campaign settings.');
            }
            if ($old !== null) {
                $this->keepRevision($dir, $uid, "$dir/$old");
            }
            WorldFiles::write("$dir/$path", $doc->toString());
            if ($old !== null && $old !== $path && is_file("$dir/$old") && !$sameFile) {
                unlink("$dir/$old");
            }
            $images = $this->index((int) $c['world_id'], $campaignId, $path, $doc);
            if ($campaignId === null) {
                $this->images->shareWithWorld($c, $images);
            }
            return $uid;
        });
    }

    private function isTaken(string $title, array $c, ?int $campaignId, string $exceptUid = ''): bool
    {
        return (bool) $this->db->value('SELECT 1 FROM {notes} n JOIN {note_names} x ON x.note_id = n.id
            WHERE x.name_key = ? AND x.is_alias = 0 AND n.world_id = ? AND n.campaign_id <=> ? AND n.uid <> ?', [WikiLinks::key($title), $c['world_id'], $campaignId, $exceptUid]);
    }

    /**
     * Copies a note and its pictures from a rules library to a campaign or its world. The copy is a new note, so nobody has had it revealed.
     *
     * @return string the id of the copy
     */
    public function copy(array $from, array $note, array $to, bool $campaignOnly): string
    {
        $campaignId = $campaignOnly ? (int) $to['id'] : null;
        $path = ($campaignOnly ? "campaigns/{$to['slug']}/" : '') . Types::folder($note['type']) . '/' . WorldFiles::name($note['title']) . '.md';
        $check = function () use ($to, $note, $campaignId, $path): void {
            if ($this->isTaken($note['title'], $to, $campaignId) || file_exists($this->files->dir($to) . "/$path")) {
                throw new NoteException("There is already a note called “{$note['title']}” there.");
            }
        };
        $check();
        [$doc] = $this->read($from, $note);
        $all = $this->images->all($from);
        $names = [];
        foreach ($this->db->all('SELECT DISTINCT name_key FROM {note_images} WHERE note_id = ?', [$note['id']]) as ['name_key' => $key]) {
            if (isset($all[$key]) && is_file($this->images->file($from, $all[$key]))) {
                $names[$key] = $this->images->copy($from, $all[$key], $to, $campaignOnly);
            }
        }
        $rename = fn (string $s): string => preg_replace_callback('/!\[\[([^\[\]|#\n]+)/u', fn ($m) => '![[' . ($names[WikiLinks::key($m[1])] ?? $m[1]), $s) ?? $s;
        // Its place in the library's tree and calendars means nothing elsewhere.
        $doc->meta = array_diff_key($doc->meta, array_flip(['parent', 'order', 'game_date', 'played', 'same_day']));
        array_walk_recursive($doc->meta, function (mixed &$v) use ($rename): void {
            $v = is_string($v) ? $rename($v) : $v;
        });
        if (is_string($doc->meta['image'] ?? null)) {
            $doc->meta['image'] = $names[WikiLinks::key($doc->meta['image'])] ?? $doc->meta['image'];
        }
        $doc->body = $rename($doc->body);
        return $this->files->locked($to, function () use ($to, $campaignId, $path, $doc, $check): string {
            $check();
            $doc->meta['id'] = $uid = $this->newUid();
            WorldFiles::write($this->files->dir($to) . "/$path", $doc->toString());
            $images = $this->index((int) $to['world_id'], $campaignId, $path, $doc);
            if ($campaignId === null) {
                $this->images->shareWithWorld($to, $images);
            }
            return $uid;
        });
    }

    /** @return list<array> notes here with a link by one of the names, where the viewer can read the link. The link's name is in `target_key`. */
    public function linking(array $c, array $keys, Viewer $v): array
    {
        if (!$keys) {
            return [];
        }
        $rows = $this->db->all('SELECT n.*, l.secret_path, l.target_key FROM {note_links} l JOIN {notes} n ON n.id = l.note_id WHERE l.target_key IN (' . implode(',', array_fill(0, count($keys), '?')) . ')
            AND n.world_id = ? AND (n.campaign_id IS NULL OR n.campaign_id = ?) ORDER BY n.title', [...array_map(strval(...), $keys), $c['world_id'], $c['id']]);
        return array_values(array_filter($rows, fn ($r) => $v->canSee($r['uid'], $r['secret_path'])));
    }

    /** @return array<string,int> how many notes of each type belong to a world or a library itself */
    public function counts(int $worldId): array
    {
        return array_map(intval(...), array_column($this->db->all('SELECT type, COUNT(*) AS n FROM {notes} WHERE world_id = ? AND campaign_id IS NULL GROUP BY type', [$worldId]), 'n', 'type'));
    }

    private function checkParent(array $c, string $uid, ?array $note, ?int $campaignId): ?string
    {
        if ($uid === '') {
            return null;
        }
        $parent = $this->find($c, $uid) ?? throw new NoteException('The parent note no longer exists. Choose another.');
        if ($campaignId === null && $parent['campaign_id'] !== null) {
            throw new NoteException("“{$parent['title']}” belongs to this campaign only, so a note shared by the whole world cannot be placed under it. Choose another parent, or let the note belong to this campaign.");
        }
        $seen = [];
        for ($at = $parent; $at !== null && !isset($seen[$at['uid']]); $at = $at['parent_uid'] === null ? null : $this->find($c, $at['parent_uid'])) {
            if ($at['uid'] === ($note['uid'] ?? null)) {
                throw new NoteException('A note cannot be placed under itself or one of its own child notes.');
            }
            $seen[$at['uid']] = true;
        }
        return $uid;
    }

    /**
     * Moves a note within the tree.
     *
     * @param string $where 'in' sorts it by title under the parent, 'before' puts it before $next, 'end' puts it last
     */
    public function move(array $c, array $note, string $parentUid, string $where, string $next = ''): void
    {
        $this->files->locked($c, function () use ($c, $note, $parentUid, $where, $next): void {
            $parent = $this->checkParent($c, $parentUid, $note, $note['campaign_id'] === null ? null : (int) $note['campaign_id']);
            if ($where === 'in') {
                $this->place($c, $note, $parent, null);
                return;
            }
            $siblings = array_values(array_filter($this->tree($c, new Viewer($this->db, (int) $c['id'], true, 0))->children($parentUid), fn ($n) => $n['uid'] !== $note['uid']));
            $at = $where === 'end' ? count($siblings) : array_search($next, array_column($siblings, 'uid'), true);
            if ($at === false) {
                throw new NoteException('The tree has changed since you opened this page. Try again.');
            }
            // Use the gap between the neighbours if there is one, so only this file changes.
            $before = $at > 0 ? $siblings[$at - 1]['sort_order'] : 0;
            $after = $at < count($siblings) ? $siblings[$at]['sort_order'] : ($before === null ? null : $before + 2000);
            if ($before !== null && $after !== null && $after - $before > 1 && $after < 2_000_000_000) {
                $this->place($c, $note, $parent, intdiv($before + $after, 2));
                return;
            }
            array_splice($siblings, $at, 0, [$note]);
            foreach ($siblings as $i => $n) {
                $this->place($c, $n, $n['uid'] === $note['uid'] ? $parent : $n['parent_uid'], ($i + 1) * 1000);
            }
        });
    }

    /** Writes a note's place in the tree to its file and the index. The caller holds the lock. */
    private function place(array $c, array $note, ?string $parent, ?int $order): void
    {
        [$doc] = $this->read($c, $note);
        $old = $doc->meta;
        unset($doc->meta['parent'], $doc->meta['order']);
        $doc->meta += array_filter(['parent' => $parent, 'order' => $order], fn ($v) => $v !== null);
        if ($doc->meta != $old) {
            WorldFiles::write($this->files->dir($c) . '/' . $note['path'], $doc->toString());
        }
        $this->db->run('UPDATE {notes} SET parent_uid = ?, sort_order = ? WHERE id = ?', [$parent, $order, $note['id']]);
    }

    /** @param callable(array<string,array>): array<string,array> $change receives the map's pins and returns the new ones */
    public function changePins(array $c, array $map, callable $change): void
    {
        $this->files->locked($c, function () use ($c, $map, $change): void {
            [$doc] = $this->read($c, $map);
            $doc->meta['pins'] = Pins::write($change(Pins::read($doc->meta)));
            if ($doc->meta['pins'] === []) {
                unset($doc->meta['pins']);
            }
            WorldFiles::write($this->files->dir($c) . '/' . $map['path'], $doc->toString());
            $this->index((int) $c['world_id'], $map['campaign_id'] === null ? null : (int) $map['campaign_id'], $map['path'], $doc);
        });
    }

    /** Replaces some of the properties at the top of a note's file, or removes those set to [], if nobody has changed the file since it was read. */
    public function changeMeta(array $c, array $note, string $baseHash, array $meta): void
    {
        $this->files->locked($c, function () use ($c, $note, $baseHash, $meta): void {
            [$doc, $hash] = $this->read($c, $note);
            if (!hash_equals($hash, $baseHash)) {
                throw new NoteException('Someone else changed this note while you were editing. Open it again in another tab, and make your changes there.');
            }
            $doc->meta = array_filter(array_merge($doc->meta, $meta), fn ($v) => $v !== []);
            WorldFiles::write($this->files->dir($c) . '/' . $note['path'], $doc->toString());
            $this->index((int) $c['world_id'], $note['campaign_id'] === null ? null : (int) $note['campaign_id'], $note['path'], $doc);
        });
    }

    /** Changes the text or properties of a note, if nobody has changed the file since it was read. The old version is kept. */
    public function changeText(array $c, array $note, string $baseHash, callable $change): void
    {
        $this->files->locked($c, function () use ($c, $note, $baseHash, $change): void {
            [$doc, $hash] = $this->read($c, $note);
            if (!hash_equals($hash, $baseHash)) {
                throw new NoteException('Someone else has changed this note.');
            }
            $before = [$doc->meta, $doc->body];
            $change($doc);
            if ($before === [$doc->meta, $doc->body]) {
                return;
            }
            $dir = $this->files->dir($c);
            $this->keepRevision($dir, $note['uid'], "$dir/{$note['path']}");
            WorldFiles::write("$dir/{$note['path']}", $doc->toString());
            $this->index((int) $c['world_id'], $note['campaign_id'] === null ? null : (int) $note['campaign_id'], $note['path'], $doc);
        });
    }

    /**
     * Follows months to their new place after a calendar has changed, in every note with a date in it and every link between calendars.
     *
     * @param array<int,int> $moved old month number => new one. A month that is not listed is gone.
     */
    public function monthsMoved(array $c, string $calendarUid, array $moved): void
    {
        $this->files->locked($c, function () use ($c, $calendarUid, $moved): void {
            $rows = $this->db->all("SELECT n.* FROM {notes} n LEFT JOIN {note_dates} d ON d.note_id = n.id WHERE n.world_id = ? AND (d.calendar_uid = ? OR n.type = 'calendar')", [$c['world_id'], $calendarUid]);
            foreach ($rows as $note) {
                try {
                    [$doc] = $this->read($c, $note);
                } catch (NoteException) {
                    continue; // its own page explains what is wrong
                }
                $before = $doc->meta;
                $date = NoteDate::read($before);
                if ($date?->calendar === $calendarUid) {
                    $doc->meta['game_date'] = $date->monthsMoved($moved)->toArray();
                }
                if ($note['type'] === 'calendar' && ($link = SameDay::read($before))) {
                    $doc->meta['same_day'] = $link->monthsMoved($note['uid'], $calendarUid, $moved)->toArray();
                }
                if ($doc->meta != $before) {
                    WorldFiles::write($this->files->dir($c) . '/' . $note['path'], $doc->toString());
                    $this->index((int) $c['world_id'], $note['campaign_id'] === null ? null : (int) $note['campaign_id'], $note['path'], $doc);
                }
            }
        });
    }

    /** Child notes move up to the deleted note's own parent. Reveals are kept until it is removed from the trash. */
    public function delete(array $c, array $note): void
    {
        $this->files->locked($c, function () use ($c, $note): void {
            $dir = $this->files->dir($c);
            $children = $this->db->all('SELECT * FROM {notes} WHERE world_id = ? AND parent_uid = ?', [$c['world_id'], $note['uid']]);
            foreach ($children as $child) {
                $this->place($c, $child, $note['parent_uid'], null);
            }
            WorldFiles::trash($dir, $note['path'], array_column($children, 'sort_order', 'uid'));
            $this->db->run('DELETE FROM {notes} WHERE id = ?', [$note['id']]);
        });
    }

    /**
     * Puts a note from the trash back in its folder, and under it the child notes that nobody has moved since.
     *
     * @param array $item from Trash
     * @return array the note's row. Its title has a number if another note has taken the old one.
     */
    public function restore(array $c, array $item): array
    {
        return $this->files->locked($c, function () use ($c, $item): array {
            if (!is_file($item['file'])) {
                throw new NoteException('This is no longer in the trash.');
            }
            $dir = $this->files->dir($c);
            $doc = Document::parse((string) file_get_contents($item['file']));
            $campaignId = str_starts_with($item['folder'], 'campaigns/') ? (int) $c['id'] : null;
            $uid = $doc->meta['id'] ?? '';
            if (!is_string($uid) || !preg_match('/^[a-z0-9]{12}$/D', $uid) || $this->db->value('SELECT 1 FROM {notes} WHERE uid = ?', [$uid])) {
                $uid = $this->newUid();
            }
            for ($i = 1, $title = $item['title']; ; $title = mb_substr($item['title'], 0, 140) . ' ' . ++$i) {
                $path = $item['folder'] . WorldFiles::name($title) . '.md';
                if (!file_exists("$dir/$path") && !$this->db->value('SELECT 1 FROM {notes} n JOIN {note_names} x ON x.note_id = n.id
                    WHERE x.name_key = ? AND x.is_alias = 0 AND n.world_id = ? AND n.campaign_id <=> ?', [WikiLinks::key($title), $c['world_id'], $campaignId])) {
                    break;
                }
            }
            $doc->meta = ['id' => $uid, 'title' => $title, 'type' => $item['type']] + $doc->meta;
            $parent = $doc->meta['parent'] ?? '';
            try {
                $parent = $this->checkParent($c, is_string($parent) ? $parent : '', null, $campaignId);
            } catch (NoteException) {
                $parent = null;
            }
            if ($parent === null) {
                unset($doc->meta['parent'], $doc->meta['order']);
            }
            $doc->body = Secrets::ensureKeys($doc->body);
            WorldFiles::write("$dir/$path", $doc->toString());
            $images = $this->index((int) $c['world_id'], $campaignId, $path, $doc);
            if ($campaignId === null) {
                $this->images->shareWithWorld($c, $images);
            }
            foreach ($item['children'] as $child => $order) {
                $row = $this->db->one('SELECT * FROM {notes} WHERE uid = ? AND world_id = ? AND parent_uid <=> ?', [$child, $c['world_id'], $parent]);
                if ($row && ($campaignId === null || (int) $row['campaign_id'] === $campaignId)) {
                    $this->place($c, $row, $uid, $order);
                }
            }
            WorldFiles::removeFolder(dirname($item['file']), $item['file']);
            return $this->find($c, $uid);
        });
    }

    /** Forgets everything about a note that was removed from the trash. */
    public function forget(array $c, string $uid): void
    {
        if (preg_match('/^[a-z0-9]{12}$/D', $uid) && !$this->db->value('SELECT 1 FROM {notes} WHERE uid = ?', [$uid])) {
            $this->db->run('DELETE FROM {reveals} WHERE note_uid = ?', [$uid]);
            $this->db->run('DELETE FROM {public_reveals} WHERE note_uid = ?', [$uid]);
            $this->db->run('DELETE FROM {comments} WHERE note_uid = ?', [$uid]);
            WorldFiles::removeFolder($this->files->dir($c) . "/.history/$uid");
        }
    }

    /** @return list<array{id:string,time:\DateTimeImmutable}> newest first */
    public function revisions(array $c, array $note): array
    {
        $out = [];
        foreach (glob($this->files->dir($c) . "/.history/{$note['uid']}/*.md") ?: [] as $f) {
            $id = basename($f, '.md');
            $time = \DateTimeImmutable::createFromFormat('Ymd-His', substr($id, 0, 15), new \DateTimeZone('UTC'));
            if ($time) {
                $out[] = ['id' => $id, 'time' => $time];
            }
        }
        return array_reverse($out);
    }

    public function revision(array $c, array $note, string $id): ?Document
    {
        $f = $this->files->dir($c) . "/.history/{$note['uid']}/$id.md";
        return preg_match('/^\d{8}-\d{6}-[0-9a-f]{12}$/', $id) && is_file($f) ? Document::parse((string) file_get_contents($f)) : null;
    }

    // ---- Index ---------------------------------------------------------

    /** Reads every file in the world again. @return array{count:int,warnings:list<string>} */
    public function reindex(array $c): array
    {
        return $this->files->locked($c, function () use ($c): array {
            $dir = $this->files->dir($c);
            $worldId = (int) $c['world_id'];
            $campaigns = array_column($this->db->all('SELECT id, slug FROM {campaigns} WHERE world_id = ?', [$worldId]), 'id', 'slug');
            $known = array_column($this->db->all('SELECT uid, path FROM {notes} WHERE world_id = ?', [$worldId]), 'path', 'uid');
            $docs = [];
            $warnings = [];
            $closed = [];
            foreach ($this->files->find($dir, '/\.md$/', closed: $closed) as $path) {
                try {
                    $docs[$path] = WorldFiles::isIndexable($path) ? Document::load("$dir/$path") : throw new NoteException('Give the file or its folder a shorter name, written in UTF-8.');
                } catch (NoteException $e) {
                    $warnings[] = mb_scrub($path) . ' was skipped. ' . $e->getMessage();
                }
            }
            foreach ($closed as $path) {
                $warnings[] = mb_scrub($path) . ' was skipped. The server may not open the folder. Check its permissions.';
            }
            // When a file was copied, the one already known keeps the id.
            uksort($docs, fn ($a, $b) => in_array($b, $known, true) <=> in_array($a, $known, true) ?: strcmp($a, $b));
            $seen = [];
            $titles = [];
            foreach ($docs as $path => $doc) {
                $parts = explode('/', $path);
                $campaignId = null;
                if ($parts[0] === 'campaigns') {
                    $campaignId = $campaigns[$parts[1] ?? ''] ?? null;
                    if ($campaignId === null) {
                        $warnings[] = "$path was skipped. No campaign uses that folder.";
                        continue;
                    }
                    $parts = array_slice($parts, 2);
                }
                $before = [$doc->meta, $doc->body];
                $uid = $own = $doc->meta['id'] ?? '';
                if (!is_string($uid) || !preg_match('/^[a-z0-9]{12}$/', $uid) || isset($seen[$uid])
                    || (!isset($known[$uid]) && $this->db->value('SELECT 1 FROM {notes} WHERE uid = ?', [$uid]))) {
                    $uid = $this->newUid();
                }
                $doc->meta['id'] = $uid;
                $name = basename($path, '.md');
                $title = $doc->meta['title'] ?? '';
                if (!is_string($title) || WorldFiles::name($title) !== $name) {
                    $title = mb_substr($name, 0, 150); // the file was renamed outside DjevelLama
                }
                $doc->meta['title'] = $title;
                $type = $doc->meta['type'] ?? '';
                $doc->meta['type'] = is_string($type) && Types::valid($type) ? $type : Types::fromFolder($parts[0] ?? '');
                $doc->body = Secrets::ensureKeys($doc->body);
                try {
                    if ($before !== [$doc->meta, $doc->body]) {
                        WorldFiles::write("$dir/$path", $doc->toString());
                    }
                } catch (NoteException $e) {
                    if ($own !== $uid) {
                        $warnings[] = "$path was skipped, since it could not be given an id. " . $e->getMessage();
                        continue;
                    }
                    $warnings[] = "$path is used as it is. " . $e->getMessage();
                    $doc->body = $before[1]; // a key that is not in the file must not be in the index
                }
                try {
                    $this->index($worldId, $campaignId === null ? null : (int) $campaignId, $path, $doc);
                } catch (\Throwable $e) {
                    if ($e instanceof \PDOException && in_array($e->errorInfo[1] ?? 0, [1205, 1213, 2006, 2013], true)) {
                        throw $e; // the database itself has a problem
                    }
                    error_log("$path: $e");
                    $warnings[] = "$path was skipped. Something in it cannot be understood. The details are in data/logs/error.log.";
                    continue;
                }
                $titleKey = $campaignId . '|' . WikiLinks::key($title);
                if (isset($titles[$titleKey])) {
                    $warnings[] = "$path has the same title as {$titles[$titleKey]}. Links will only reach one of them.";
                }
                $titles[$titleKey] = $path;
                $seen[$uid] = true;
            }
            foreach (array_diff_key($known, $seen) as $uid => $_) {
                $this->db->run('DELETE FROM {notes} WHERE uid = ? AND world_id = ?', [$uid, $worldId]);
            }
            array_push($warnings, ...$this->images->scan($c, $campaigns));
            return ['count' => count($seen), 'warnings' => $warnings];
        });
    }

    /** @return list<string> name keys of the pictures it shows */
    private function index(int $worldId, ?int $campaignId, string $path, Document $doc): array
    {
        $uid = $doc->meta['id'];
        $title = $doc->meta['title'];
        $parent = $doc->meta['parent'] ?? null;
        $parent = is_string($parent) && preg_match('/^[a-z0-9]{12}$/D', $parent) ? $parent : null;
        $order = is_int($doc->meta['order'] ?? null) && abs($doc->meta['order']) < 2_000_000_000 ? $doc->meta['order'] : null;
        $chunks = ['' => implode("\n", array_filter([
            $title,
            implode(' ', array_map(fn ($t) => "#$t", $doc->list('tags'))),
            implode("\n", array_map(fn ($k, $v) => ImageEmbeds::strip("$k: $v"), array_keys($doc->shownProperties()), $doc->shownProperties())),
        ]))];
        $links = [];
        $images = [];
        $addLinks = function (string $text, string $path) use (&$links, &$images): void {
            [$names, $pictures] = $this->markdown->references($text);
            foreach ($names as $name) {
                $links["$path|$name"] = [$name, $path];
            }
            foreach ($pictures as $name) {
                $images["$path|$name"] = [$name, $path];
            }
        };
        foreach ($doc->shownProperties() as $value) {
            $addLinks($value, '');
        }
        $stats = [];
        foreach ($doc->stats() as $system => $fields) {
            foreach ($fields as $name => $value) {
                if (Hints::in($value)) {
                    continue;
                }
                $key = Fields::fieldKey((string) $system, $doc->meta['type'], (string) $name);
                $chunks[$key] = "$name: " . ImageEmbeds::strip($value);
                $stats[$key] = $value;
                foreach ($this->markdown->references($value)[0] as $link) {
                    $links["$key|$link"] = [$link, $key];
                }
            }
        }
        if ($doc->meta['type'] === 'calendar') {
            try {
                $calendar = CampaignDate::calendar($doc);
                $chunks[''] .= "\n" . implode("\n", [...array_column($calendar?->months ?? [], 'name'), ...$calendar?->weekdays ?? [], ...array_column($calendar?->moons ?? [], 'name')]);
            } catch (NoteException) {
                // Its own page explains what is wrong.
            }
        }
        if ($doc->meta['type'] === 'map') {
            if (is_string($doc->meta['image'] ?? null)) {
                $key = WikiLinks::key($doc->meta['image']);
                $images["|$key"] = [$key, ''];
            }
            foreach (Pins::read($doc->meta) as $id => $pin) {
                $at = $pin['hidden'] ? $id : '';
                $chunks[$at] ??= ''; // lets secretKeys() find every hidden pin
                if ($pin['note'] !== '') {
                    // Its label is not searchable, since it may give away a hidden note.
                    $key = WikiLinks::key($pin['note']);
                    $links["$at|$key"] = [$key, $at];
                } else {
                    $chunks[$at] .= "\n" . $pin['label'];
                }
            }
        }
        if ($doc->meta['type'] === 'encounter') {
            foreach (Encounter::read($doc->meta) as $o) {
                // Nobody can be let in by this key, so only those who see everything find it.
                $key = WikiLinks::key($o['note']);
                $links[Secrets::UNKEYED . "|$key"] = [$key, Secrets::UNKEYED];
                $chunks[Secrets::UNKEYED] = ltrim(($chunks[Secrets::UNKEYED] ?? '') . "\n" . $o['note']);
            }
        }
        Secrets::walk(Secrets::parse($doc->body), function (array $node, string $path) use (&$chunks, $addLinks): void {
            $text = Hints::strip($node['text'] ?? $node['title']);
            $chunks[$path] = ltrim(($chunks[$path] ?? '') . "\n" . ImageEmbeds::strip(Boxes::strip($text)));
            if (isset($node['text'])) {
                $addLinks($text, $path);
            }
        });
        $this->db->transaction(function () use ($uid, $title, $parent, $order, $worldId, $campaignId, $path, $doc, $chunks, $links, $images, $stats): void {
            $this->db->run('INSERT INTO {notes} (uid, world_id, campaign_id, parent_uid, sort_order, type, title, path, tags, updated_at) VALUES (?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())
                ON DUPLICATE KEY UPDATE campaign_id = VALUES(campaign_id), parent_uid = VALUES(parent_uid), sort_order = VALUES(sort_order), type = VALUES(type), title = VALUES(title), path = VALUES(path), tags = VALUES(tags), updated_at = VALUES(updated_at)',
                [$uid, $worldId, $campaignId, $parent, $order, $doc->meta['type'], $title, $path, json_encode($doc->list('tags'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
            $id = (int) $this->db->value('SELECT id FROM {notes} WHERE uid = ?', [$uid]);
            foreach (['note_names', 'note_links', 'note_images', 'note_chunks', 'note_dates', 'note_stats'] as $t) {
                $this->db->run("DELETE FROM {{$t}} WHERE note_id = ?", [$id]);
            }
            if ($date = NoteDate::read($doc->meta)) {
                $this->db->run('INSERT INTO {note_dates} VALUES (?,?,?,?,?,?,?,?,?)', [$id, $date->calendar, ...$date->start, ...$date->end, (int) $date->yearly]);
            }
            $names = [WikiLinks::key($title) => 0];
            foreach ([basename($path, '.md'), ...$doc->list('aliases')] as $alias) {
                $names += [WikiLinks::key($alias) => 1];
            }
            foreach ($names as $key => $isAlias) {
                $this->db->run('INSERT INTO {note_names} VALUES (?,?,?)', [$id, (string) $key, $isAlias]);
            }
            $this->db->insertAll('{note_links} (note_id, target_key, secret_path)', array_map(fn ($l) => [$id, ...$l], array_values($links)));
            $this->db->insertAll('{note_images} (note_id, name_key, secret_path)', array_map(fn ($i) => [$id, ...$i], array_values($images)));
            foreach ($stats as $key => $value) {
                $this->db->run('INSERT INTO {note_stats} VALUES (?,?,?,?)', [$id, $key, mb_strcut($value, 0, 60000), Fields::number($value)]);
            }
            foreach ($chunks as $secretPath => $text) {
                $this->db->run('INSERT INTO {note_chunks} (note_id, secret_path, body) VALUES (?,?,?)', [$id, (string) $secretPath, $text]);
            }
        });
        return array_column($images, 0);
    }

    // ---- Files ---------------------------------------------------------

    private function keepRevision(string $dir, string $uid, string $file): void
    {
        if (!is_file($file)) {
            return;
        }
        $h = "$dir/.history/$uid";
        WorldFiles::ensureDir($h);
        copy($file, "$h/" . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(6)) . '.md');
        foreach (array_slice(array_reverse(glob("$h/*.md") ?: []), self::KEEP_REVISIONS) as $old) {
            unlink($old);
        }
    }

    private function newUid(): string
    {
        return bin2hex(random_bytes(6));
    }
}
