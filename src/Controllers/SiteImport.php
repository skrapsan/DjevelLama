<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\{App, Themes, ThemeStore, Todo, Unzip};
use DjevelLama\Notes\{Document, Fields, ImageCleaner, ImageStore, Journal, NoteException, Types, WorldFiles};
use DjevelLama\Tables\TableStore;

/**
 * Makes a new world, or a new library, from a file that ExportController::site() wrote. Everything in it gets new ids, so it never
 * touches what is on the site. The file may have been changed by anyone, so every part is checked as if it came from a stranger.
 */
final class SiteImport extends Controller
{
    private const TEXT = 5 << 20;
    private const ID = '/^[a-z0-9]{12}$/D';

    private Unzip $zip;
    /** The folder everything is in, when somebody has packed the file again. */
    private string $top = '';
    private array $about;
    /** @var array<string,string> old ids of notes => new ones */
    private array $ids = [];
    /** @var array<string,bool> the old ids of notes that were in the file */
    private array $seen = [];
    /** @var array<string,int> new id => when the file was changed */
    private array $times = [];
    private array $warnings = [];
    private array $worlds = [];
    private array $covers = [];
    private ?array $campaigns = null;

    public function __construct(App $app, string $file)
    {
        parent::__construct($app);
        $this->zip = new Unzip($file);
        $names = $this->zip->names();
        $index = array_find($names, fn ($n) => preg_match('#^([^/]+/)?djevellama\.json$#D', $n) === 1)
            ?? throw new NoteException(in_array(\DjevelLama\ContentPack::ABOUT, $names, true) ? 'This is a content pack. Open the settings of the world it is for, and choose Content packs.' : (array_any($names, fn ($n) => str_ends_with($n, '.md')) ? 'This looks like plain Markdown. Only files exported “for DjevelLama” can be imported.' : 'This file was not exported from DjevelLama.'));
        $this->top = substr($index, 0, -strlen('djevellama.json'));
        $about = json_decode((string) $this->zip->read($index, 50 << 20), true);
        if (!is_array($about) || !is_int($about['format'] ?? null) || !is_array($about['world'] ?? null) || !in_array($about['kind'] ?? null, ['world', 'campaign', 'library'], true)) {
            throw new NoteException('The file is damaged, so its contents cannot be read.');
        }
        if ($about['format'] > ExportController::FORMAT) {
            throw new NoteException('This file comes from a newer version of DjevelLama. Update this site first.');
        }
        $this->about = $about;
    }

    /** What is in the file, for the person to look at. */
    public function plan(): array
    {
        $kind = $this->about['kind'];
        $counts = ['notes' => 0, 'pictures' => 0, 'versions' => 0];
        foreach ($this->zip->names() as $n) {
            $n = substr($n, strlen($this->top));
            $counts['versions'] += (int) preg_match('#^(world|libraries/[^/]+)/\.history/#', $n);
            $counts['notes'] += (int) preg_match('#^(world|libraries/[^/]+)/(?!\.).*\.md$#', $n);
            $counts['pictures'] += (int) (preg_match('#^(world|libraries/[^/]+)/(?!\.)#', $n) && preg_match(ImageStore::FILES, $n));
        }
        $people = [];
        foreach ($this->campaigns() as $x) {
            foreach ($x['members'] as $m) {
                $people[$m['name']]['roles'][] = self::ROLES[$m['role']] . " in {$x['name']}";
            }
            foreach ($x['reveals'] as $r) {
                $people += $r['to'] === null ? [] : [$r['to'] => []];
            }
            foreach ($x['comments'] as $r) {
                $people[$r['by']]['comments'] = ($people[$r['by']]['comments'] ?? 0) + 1;
            }
            foreach ($this->journals($x['folder']) as $doc) {
                $author = self::text($doc->meta['author'] ?? null);
                $people[$author]['entries'] = ($people[$author]['entries'] ?? 0) + 1;
            }
        }
        $libraries = [];
        foreach ($this->libraries() as $l) {
            $libraries[$l['folder']] = ['name' => $l['name'], 'here' => true];
        }
        foreach ($this->campaigns() as $x) {
            foreach ($x['libraries'] as $l) {
                $libraries += [$l['folder'] => ['name' => $l['name'], 'here' => false]];
            }
        }
        unset($people['']);
        return ['kind' => $kind, 'name' => $this->name(), 'made' => self::time($this->about['made'] ?? null), 'counts' => $counts, 'campaigns' => array_column($this->campaigns(), 'name'),
            'people' => array_map(fn ($n, $p) => ['name' => (string) $n] + $p + ['roles' => [], 'comments' => 0, 'entries' => 0], array_keys($people), $people), 'libraries' => $libraries];
    }

    /**
     * @param array<int,string> $people username here by the place of the person in plan()
     * @param array<string,string> $libraries by folder: "new", the id of one that is here, or "" to leave it out
     * @param list<int|string> $usable ids of the libraries the user may use
     */
    public function run(array $user, string $name, array $people, array $libraries, array $usable): array
    {
        if (!self::validName($name)) {
            throw new NoteException('Give it a name of up to 120 characters.');
        }
        $plan = $this->plan();
        $accounts = $this->accounts($plan['people'], $people);
        try {
            // All or nothing, also when the server stops it halfway.
            return $this->app->db->transaction(fn () => $this->build($user, $name, $accounts, $plan, $libraries, array_map(strval(...), $usable)));
        } catch (\Throwable $e) {
            foreach ($this->worlds as $w) {
                WorldFiles::removeTree($this->app->worldFiles->dir($w));
            }
            foreach ($this->covers as $file) {
                @unlink($file);
            }
            throw $e;
        }
    }

    private function build(array $user, string $name, array $accounts, array $plan, array $choices, array $usable): array
    {
        $db = $this->app->db;
        $me = (int) $user['id'];
        $isLibrary = $this->about['kind'] === 'library';
        $left = ['entries' => 0, 'comments' => 0];

        $world = $this->newWorld($name, $me, $isLibrary);
        $campaigns = [];
        $asked = [];
        foreach ($isLibrary ? [] : $this->campaigns() as $x) {
            $slug = $this->slug('campaigns', $x['name']);
            $id = $db->insert('INSERT INTO {campaigns} (world_id, slug, name, summary, created_at) VALUES (?,?,?,?,?)', [$world['world_id'], $slug, $x['name'], $x['summary'], $x['created'] ?? gmdate('Y-m-d H:i:s')]);
            $db->run('INSERT INTO {members} (campaign_id, user_id, role) VALUES (?,?,?)', [$id, $me, 'gm']);
            foreach ($x['members'] as $m) {
                $who = $accounts[$m['name']] ?? null;
                if ($who !== null && $who['id'] !== $me) {
                    // The one who imports it is its game master. The others decide for themselves.
                    $this->app->offers->add($id, $who['id'], $m['role'] === 'gm' ? 'cogm' : $m['role']);
                    $asked[$who['username']] = true;
                }
            }
            $campaigns[$x['folder']] = ['id' => $id, 'slug' => $slug] + $x + $world;
        }
        $this->files('world', $world, array_map(fn ($x) => $x['slug'], $campaigns));
        foreach ($campaigns as $folder => $x) {
            foreach ($this->journals((string) $folder) as $doc) {
                $who = $accounts[self::text($doc->meta['author'] ?? null)] ?? null;
                if ($who === null) {
                    $left['entries']++;
                    continue;
                }
                $uid = $this->newId();
                $meta = ['id' => $uid, 'title' => self::text($doc->meta['title'] ?? null), 'author' => $who['username'], 'readers' => $doc->meta['readers'] ?? 'me', 'written' => self::time($doc->meta['written'] ?? null) ?? gmdate('Y-m-d H:i:s')];
                WorldFiles::write($this->app->worldFiles->dir($world) . "/.journals/{$x['slug']}/$uid.md", new Document($meta, $doc->body)->toString());
            }
        }
        $this->finish($world, $this->about['world']);

        $used = [];
        foreach ($isLibrary ? [] : $plan['libraries'] as $folder => $l) {
            $to = $choices[$folder] ?? '';
            if ($to === 'new' && $l['here']) {
                $row = array_find($this->libraries(), fn ($r) => $r['folder'] === (string) $folder);
                $new = $this->newWorld($l['name'], $me, true);
                $this->files("libraries/$folder", $new, []);
                $this->finish($new, $row);
                $used[$folder] = $new['world_id'];
            } elseif ($to !== '' && in_array($to, $usable, true)) {
                $used[$folder] = (int) $to;
            }
        }
        $notes = array_column($db->all('SELECT uid, campaign_id, type FROM {notes} WHERE world_id = ?', [$world['world_id']]), null, 'uid');
        foreach ($campaigns as $x) {
            $this->app->journal->reindex($x);
            $sets = $this->app->fields->sets($world);
            $calendar = $this->here($x['today']['calendar']);
            if (!isset($notes[(string) $calendar])) {
                $calendar = null;
            }
            $db->run('UPDATE {campaigns} SET game_system = ?, theme = ?, picture = ?, calendar_uid = ?, today_year = ?, today_month = ?, today_day = ? WHERE id = ?',
                [isset($sets[(string) $x['game_system']]) ? $x['game_system'] : null, $this->theme($world, $x['theme']), $this->cover($x['picture']), $calendar, ...$calendar === null ? [1, 0, 0] : $x['today']['date'], $x['id']]);
            foreach ($x['libraries'] as $l) {
                if (isset($used[$l['folder']])) {
                    $db->run('INSERT IGNORE INTO {campaign_libraries} (campaign_id, library_id, open_types) VALUES (?,?,?)', [$x['id'], $used[$l['folder']], implode(',', $l['open_types'])]);
                }
            }
            $kept = [];
            $target = function (string $old) use (&$kept, $x): ?string {
                // An entry of a library that was here all along has kept its id.
                return $this->here($old) ?? ($kept[$old] ??= $this->app->db->value('SELECT n.uid FROM {notes} n JOIN {campaign_libraries} l ON l.library_id = n.world_id WHERE n.uid = ? AND l.campaign_id = ?', [$old, $x['id']]) ?? false) ?: null;
            };
            foreach ($x['reveals'] as $r) {
                $uid = $target($r['note']);
                $to = $r['to'] === null ? 0 : $accounts[$r['to']]['id'] ?? null;
                if ($uid !== null && $to !== null) {
                    $db->run('INSERT IGNORE INTO {reveals} VALUES (?,?,?,?,?)', [$x['id'], $uid, $r['part'], $to, $r['at']]);
                }
            }
            foreach ($x['todo'] as $n => $r) {
                $db->run('INSERT INTO {todos} (campaign_id, body, created_at, done_at, position) VALUES (?,?,?,?,?)', [$x['id'], $r['text'], $r['at'], $r['done'], $n + 1]);
            }
            foreach ($x['comments'] as $r) {
                $who = $accounts[$r['by']] ?? null;
                $uid = $target($r['note']);
                if ($who === null) {
                    $left['comments']++;
                } elseif ($uid !== null) {
                    $db->run('INSERT INTO {comments} (campaign_id, note_uid, user_id, body, created_at, edited_at) VALUES (?,?,?,?,?,?)', [$x['id'], $uid, $who['id'], $r['text'], $r['at'], $r['edited']]);
                }
            }
        }
        foreach ($isLibrary ? [] : self::rows($this->about['public'] ?? null) as $r) {
            $uid = $this->here(self::text($r['note'] ?? null));
            if (isset($notes[(string) $uid]) && ($part = self::part($r)) !== null) {
                $db->run('INSERT IGNORE INTO {public_reveals} VALUES (?,?,?,?)', [$uid, $part, (int) $notes[$uid]['campaign_id'], self::time($r['at'] ?? null) ?? gmdate('Y-m-d H:i:s')]);
            }
        }
        return ['world' => $world, 'campaigns' => array_values($campaigns), 'libraries' => array_slice($this->worlds, 1), 'isLibrary' => $isLibrary, 'left' => $left, 'asked' => array_map(strval(...), array_keys($asked)), 'warnings' => $this->warnings];
    }

    /** @return array<string,array{id:int,username:string}> accounts here by the names in the file */
    private function accounts(array $people, array $chosen): array
    {
        $out = [];
        $taken = [];
        foreach ($people as $i => $p) {
            $name = $chosen[$i] ?? '';
            if ($name === '') {
                continue;
            }
            $u = $this->app->db->one('SELECT id, username FROM {users} WHERE username = ? AND is_active = 1', [$name]) ?? throw new NoteException("Nobody here has the username “{$name}”. Leave the box empty to leave them out.");
            if (isset($taken[$u['id']])) {
                throw new NoteException("You have chosen {$u['username']} for two people. Each account can only be one of them.");
            }
            $taken[$u['id']] = true;
            $out[$p['name']] = ['id' => (int) $u['id'], 'username' => $u['username']];
        }
        return $out;
    }

    private function newWorld(string $name, int $owner, bool $library): array
    {
        $id = $this->addWorld($name, $owner, null, $library);
        $w = ['id' => 0, 'world_id' => $id, 'world_slug' => $this->app->db->value('SELECT slug FROM {worlds} WHERE id = ?', [$id]), 'name' => $name];
        if (file_exists($this->app->worldFiles->dir($w))) {
            // Never write into a folder left by another world.
            $w['world_slug'] = substr($w['world_slug'], 0, 60) . '-' . bin2hex(random_bytes(4));
            $this->app->db->run('UPDATE {worlds} SET slug = ? WHERE id = ?', [$w['world_slug'], $id]);
        }
        $this->worlds[$id] = $w;
        return $w;
    }

    /** Builds the index, and then sets what depends on the files. */
    private function finish(array $w, array $about): void
    {
        $result = $this->app->notes->reindex($w);
        array_push($this->warnings, ...$result['warnings']);
        $system = self::text($about['game_system'] ?? null);
        $this->app->db->run('UPDATE {worlds} SET game_system = ?, theme = ?, picture = ? WHERE id = ?', [isset($this->app->fields->sets($w)[$system]) ? $system : null, $this->theme($w, $about['theme'] ?? null), $this->cover(self::text($about['picture'] ?? null)), $w['world_id']]);
        foreach ($this->app->db->all('SELECT uid FROM {notes} WHERE world_id = ?', [$w['world_id']]) as $n) {
            if (isset($this->times[$n['uid']])) {
                $this->app->db->run('UPDATE {notes} SET updated_at = ? WHERE uid = ?', [gmdate('Y-m-d H:i:s', $this->times[$n['uid']]), $n['uid']]);
            }
        }
    }

    /** @param array<string,string> $campaigns new address names by the folder in the file */
    private function files(string $from, array $w, array $campaigns): void
    {
        $dir = $this->app->worldFiles->dir($w);
        WorldFiles::ensureDir($dir);
        $start = "$this->top$from/";
        foreach ($this->zip->names() as $full) {
            if (!str_starts_with($full, $start)) {
                continue;
            }
            $path = substr($full, strlen($start));
            if (str_starts_with($path, '.journals/')) {
                continue; // those need to know who wrote them
            }
            $to = $this->place($path, $campaigns);
            $data = $to === null ? null : $this->content($full, $to);
            if ($data === null || file_exists("$dir/$to")) {
                $this->warnings[] = mb_scrub($path) . ' was left out. ' . ($to === null ? 'It does not belong in such a file.' : ($data === null ? 'It is damaged, too large, or not what its name says.' : 'Another file has the same name.'));
                continue;
            }
            WorldFiles::write("$dir/$to", $data);
        }
    }

    private function theme(array $w, mixed $id): ?string
    {
        return $this->app->hasTheme($w, $id) ? $id : null;
    }

    /** Where a file goes in the world's folder, or null for one that has no place there. */
    private function place(string $path, array $campaigns): ?string
    {
        if (!mb_check_encoding($path, 'UTF-8') || strlen($path) > 480) {
            return null;
        }
        if (preg_match('#^\.fields/' . Fields::ID . '\.yaml$#D', $path)) {
            return $path;
        }
        if (preg_match('#^\.tables/' . TableStore::ID . '\.yaml$#D', $path)) {
            return $path;
        }
        if (preg_match('#^\.themes/(?:' . ThemeStore::ID . '\.yaml|' . ThemeStore::PICTURE . ')$#D', $path)) {
            return $path;
        }
        if (preg_match('#^\.templates/(\w+)\.md$#D', $path, $m)) {
            return in_array($m[1], array_map(Types::folder(...), array_keys(Types::ALL)), true) ? $path : null;
        }
        if (preg_match('#^\.history/([a-z0-9]{12})/(\d{8}-\d{6}-[0-9a-f]{12}\.md)$#D', $path, $m)) {
            return '.history/' . $this->mapped($m[1]) . "/$m[2]";
        }
        $parts = explode('/', $path);
        foreach ($parts as $p) {
            if ($p === '' || $p[0] === '.' || strlen($p) > 250 || preg_match('/[\x00-\x1f\x7f\\\\:*?"<>|]/', $p)) {
                return null;
            }
        }
        // Some web servers would run picture.php.jpg as a program.
        if (!preg_match('/\.md$/D', $path) && (!preg_match(ImageStore::FILES, $path) || preg_match('/\.(ph\w*|cgi|pl|py|s?html?|asp\w*|jsp)\./i', basename($path)))) {
            return null;
        }
        if ($parts[0] === 'campaigns') {
            if (count($parts) < 3 || !isset($campaigns[$parts[1]])) {
                return null;
            }
            $parts[1] = $campaigns[$parts[1]];
        }
        return implode('/', $parts);
    }

    /** What to write, with new ids in notes and pictures cleaned in the same way as when they are uploaded. */
    private function content(string $full, string $to): ?string
    {
        if (preg_match(ImageStore::FILES, $to)) {
            return self::picture($this->zip->read($full, 64 << 20), array_keys(ImageStore::TYPES));
        }
        $data = $this->zip->read($full, self::TEXT);
        if ($data === null || !self::isCalm($data)) {
            return null;
        }
        if ($to[0] === '.' && !str_starts_with($to, '.history/')) {
            return $data;
        }
        try {
            $doc = Document::parse($data);
        } catch (NoteException) {
            return null;
        }
        $old = $doc->meta['id'] ?? null;
        $known = is_string($old) && preg_match(self::ID, $old);
        if (str_starts_with($to, '.history/')) {
            $doc->meta['id'] = explode('/', $to)[1];
        } else {
            $id = $known && !isset($this->seen[$old]) ? $this->mapped($old) : $this->newId();
            $this->seen += $known ? [$old => true] : [];
            $doc->meta = ['id' => $id] + $doc->meta;
            $this->times[$id] = $this->zip->time($full);
        }
        if (is_string($doc->meta['parent'] ?? null)) {
            $doc->meta['parent'] = $this->mapped($doc->meta['parent']);
        }
        foreach (['game_date', 'same_day'] as $k) {
            if (is_string($doc->meta[$k]['calendar'] ?? null)) {
                $doc->meta[$k]['calendar'] = $this->mapped($doc->meta[$k]['calendar']);
            }
        }
        return $doc->toString();
    }

    /** YAML can refer to itself so often that a short text grows without end. DjevelLama itself never writes such references. */
    private static function isCalm(string $data): bool
    {
        $head = preg_match('/\A(?:\xEF\xBB\xBF)?---[ \t]*\R(.*?)^---[ \t]*$/ms', $data, $m) ? $m[1] : $data;
        return preg_match_all('/(?:^|[\s,\[{])\*[\w-]+(?=[\s,\]}]|$)/m', $head) <= 10 || !preg_match('/(?:^|[:\-,\[{]\s*)&[^\s,\[\]{}]+/m', $head);
    }

    /** The new id for an old one. Whatever has the same old id gets the same new one. */
    private function mapped(string $old): string
    {
        return preg_match(self::ID, $old) ? $this->ids[$old] ??= $this->newId() : '';
    }

    /** The new id of a note that came with the file. */
    private function here(?string $old): ?string
    {
        return isset($this->seen[(string) $old]) ? $this->ids[$old] : null;
    }

    private function newId(): string
    {
        do {
            $id = bin2hex(random_bytes(6));
        } while ($this->app->db->value('SELECT 1 FROM {notes} WHERE uid = ? UNION SELECT 1 FROM {journal} WHERE uid = ?', [$id, $id]));
        return $id;
    }

    private function cover(?string $name): ?string
    {
        if ($name === null || !preg_match('/^[a-f0-9]{24}\.(jpg|png|webp)$/D', $name)) {
            return null;
        }
        $data = self::picture($this->zip->read("{$this->top}covers/$name", 2 << 20), ['image/jpeg', 'image/png', 'image/webp']);
        if ($data === null) {
            return null;
        }
        $id = bin2hex(random_bytes(12));
        WorldFiles::write($this->covers[] = "{$this->app->dataDir}/pictures/$id", $data);
        return $id;
    }

    /** The picture without what cameras add, or null when it is not one of these types. */
    private static function picture(?string $data, array $types): ?string
    {
        $mime = $data === null ? '' : (string) (@getimagesizefromstring($data)['mime'] ?? '');
        try {
            return in_array($mime, $types, true) ? ImageCleaner::clean($data, $mime) : null;
        } catch (NoteException) {
            return null;
        }
    }

    /** @return iterable<Document> */
    private function journals(string $folder): iterable
    {
        $start = "{$this->top}world/.journals/$folder/";
        foreach ($this->zip->names() as $n) {
            if (str_starts_with($n, $start) && preg_match('#^[a-z0-9]{12}\.md$#D', substr($n, strlen($start)))) {
                $data = $this->zip->read($n, self::TEXT);
                try {
                    if ($data !== null && self::isCalm($data)) {
                        $doc = Document::parse($data);
                        $doc->meta['readers'] = isset(Journal::READERS[self::text($doc->meta['readers'] ?? null)]) ? $doc->meta['readers'] : 'me';
                        yield $doc;
                    }
                } catch (NoteException) {
                    continue;
                }
            }
        }
    }

    private function name(): string
    {
        $name = self::text($this->about['world']['name'] ?? null);
        return self::validName($name) ? $name : 'Imported world';
    }

    /** @return list<array> the libraries whose files are in the file */
    private function libraries(): array
    {
        $out = [];
        foreach ($this->about['kind'] === 'library' ? [] : self::rows($this->about['libraries'] ?? null) as $l) {
            if (self::isFolder($l['folder'] ?? null)) {
                $out[] = ['folder' => $l['folder'], 'name' => self::validName($n = self::text($l['name'] ?? null)) ? $n : 'Imported library', 'game_system' => $l['game_system'] ?? null, 'picture' => $l['picture'] ?? null];
            }
        }
        return $out;
    }

    /** @return list<array> the campaigns, with only what has the right form */
    private function campaigns(): array
    {
        if ($this->campaigns !== null) {
            return $this->campaigns;
        }
        $out = [];
        foreach (self::rows($this->about['campaigns'] ?? null) as $x) {
            if (!self::isFolder($x['folder'] ?? null) || isset($out[$x['folder']])) {
                continue;
            }
            $date = $x['today']['date'] ?? null;
            $date = is_array($date) && array_is_list($date) && count($date) === 3 && array_all($date, fn ($n) => is_int($n)) && abs($date[0]) <= 100_000 && min($date[1], $date[2]) >= 0 && max($date[1], $date[2]) <= 1000 ? $date : [1, 0, 0];
            $members = [];
            foreach (self::rows($x['members'] ?? null) as $m) {
                if (isset(self::ROLES[self::text($m['role'] ?? null)]) && ($n = self::text($m['name'] ?? null)) !== '') {
                    $members[$n] ??= ['name' => $n, 'role' => $m['role']];
                }
            }
            $out[$x['folder']] = ['folder' => $x['folder'], 'name' => self::validName($n = self::text($x['name'] ?? null)) ? $n : 'Imported campaign', 'summary' => mb_substr(is_string($x['summary'] ?? null) ? trim($x['summary']) : '', 0, 1000),
                'game_system' => self::text($x['game_system'] ?? null), 'theme' => self::text($x['theme'] ?? null), 'picture' => self::text($x['picture'] ?? null), 'created' => self::time($x['created'] ?? null), 'today' => ['calendar' => self::text($x['today']['calendar'] ?? null), 'date' => $date], 'members' => array_values($members),
                'libraries' => array_values(array_map(fn ($l) => ['folder' => $l['folder'], 'name' => self::text($l['name'] ?? null) ?: $l['folder'], 'open_types' => array_values(array_filter(is_array($l['open_types'] ?? null) ? $l['open_types'] : [], fn ($t) => is_string($t) && Types::valid($t)))],
                    array_filter(self::rows($x['libraries'] ?? null), fn ($l) => self::isFolder($l['folder'] ?? null)))),
                'reveals' => array_values(array_filter(array_map(fn ($r) => ['note' => self::text($r['note'] ?? null), 'part' => self::part($r), 'to' => array_key_exists('to', $r) && $r['to'] === null ? null : self::text($r['to'] ?? null), 'at' => self::time($r['at'] ?? null) ?? gmdate('Y-m-d H:i:s')],
                    self::rows($x['reveals'] ?? null)), fn ($r) => $r['part'] !== null && $r['to'] !== '')), // when it is unclear who it is for, nobody gets it
                'comments' => array_values(array_filter(array_map(fn ($r) => ['note' => self::text($r['note'] ?? null), 'by' => self::text($r['by'] ?? null), 'text' => mb_substr(is_string($r['text'] ?? null) ? trim($r['text']) : '', 0, 5000), 'at' => self::time($r['at'] ?? null) ?? gmdate('Y-m-d H:i:s'), 'edited' => self::time($r['edited'] ?? null)],
                    self::rows($x['comments'] ?? null)), fn ($r) => $r['text'] !== '' && $r['by'] !== '')),
                'todo' => array_slice(array_values(array_filter(array_map(fn ($r) => ['text' => mb_substr(self::text($r['text'] ?? null), 0, Todo::LONGEST), 'at' => self::time($r['at'] ?? null) ?? gmdate('Y-m-d H:i:s'), 'done' => self::time($r['done'] ?? null)],
                    self::rows($x['todo'] ?? null)), fn ($r) => $r['text'] !== '')), 0, 300)];
        }
        return $this->campaigns = array_values($out);
    }

    private static function rows(mixed $v): array
    {
        return array_values(array_filter(is_array($v) ? $v : [], 'is_array'));
    }

    private static function isFolder(mixed $v): bool
    {
        return is_string($v) && preg_match('/^[a-z0-9-]{1,80}$/D', $v) === 1;
    }

    private static function part(array $r): ?string
    {
        $part = $r['part'] ?? null;
        return is_string($part) && preg_match('/^[a-z0-9+~]{0,12}$/D', $part) ? $part : null;
    }

    /** One line of text, which fits in the database. */
    private static function text(mixed $v): string
    {
        return is_scalar($v) ? mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $v) ?? ''), 0, 150) : '';
    }

    private static function time(mixed $v): ?string
    {
        $t = is_string($v) && preg_match('/^(\d{4}-\d\d-\d\d)[T ](\d\d:\d\d:\d\d)Z?$/D', $v, $m) ? strtotime("$m[1] $m[2] UTC") : false;
        return $t === false || $t < 0 ? null : gmdate('Y-m-d H:i:s', min($t, time()));
    }
}
