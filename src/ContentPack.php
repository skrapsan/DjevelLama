<?php
declare(strict_types=1);

namespace DjevelLama;

use DjevelLama\Notes\{Document, Fields, NoteException, Systems, Types};
use DjevelLama\Tables\{Defaults, Roller, TableStore};
use Symfony\Component\Yaml\Yaml;

/**
 * Content packs: what a world has made of fields, random tables, ancestries, note templates and themes, in one ZIP file for
 * other worlds and sites. Each thing in a pack is compared with what the world has, and only changed if the person says so.
 */
final class ContentPack
{
    public const ABOUT = 'djevellama-pack.json';
    private const FORMAT = 1;
    private const MOST = 50 << 20;
    private const MAX = 400;
    private const TEXT = 1_000_000;
    private const PICTURE = 5_000_000;
    private const KINDS = ['fields' => 'Fields', 'tables' => 'Random tables', 'ancestries' => 'Ancestries', 'templates' => 'Note templates', 'themes' => 'Themes'];
    /** Rules libraries have only these. */
    private const LIBRARY = ['fields', 'templates'];

    public function __construct(private App $app, private array $c)
    {
    }

    // ---- Making one ------------------------------------------------------

    /** What this world has that is its own or changed. @return array<string,array{kind:string,name:string}> by key */
    public function contents(): array
    {
        $out = [];
        $add = function (string $kind, int|string $id, string $name) use (&$out): void {
            if ($this->takes($kind)) {
                $out["$kind/$id"] = ['kind' => self::KINDS[$kind], 'name' => $name];
            }
        };
        foreach ($this->app->fields->sets($this->c) as $id => $s) {
            if ($s['hash'] !== '' && $s['error'] === '') {
                $add('fields', $id, $s['own'] ? $s['name'] : "Changes to {$s['name']}");
            }
        }
        foreach ($this->app->tables->all($this->c) as $id => $t) {
            if ($t['hash'] !== '' && $t['error'] === '' && $t['entries']) {
                $add('tables', $id, $t['own'] ? $t['name'] : "Changes to {$t['name']}");
            }
        }
        $a = $this->ancestries();
        if ($a['changed'] && $a['error'] === '' && $a['list']) {
            $add('ancestries', 'all', 'Ancestries and their names');
        }
        foreach (array_keys(Types::ALL) as $type) {
            $t = $this->app->templates->get($this->c, $type);
            if ($t['own'] && $t['error'] === '') {
                $add('templates', Types::folder($type), Types::plural($type));
            }
        }
        foreach ($this->app->themes->all($this->c) as $id => $t) {
            $add('themes', $id, $t['name']);
        }
        return $out;
    }

    /** @param list<string> $keys from contents() */
    public function make(array $keys, string $name, string $about, string $author): Zip
    {
        $name = self::line($name, 80);
        $keys = array_values(array_intersect(array_map(strval(...), array_keys($this->contents())), $keys));
        if ($name === '' || !$keys) {
            throw new NoteException($name === '' ? 'Give the pack a name.' : 'Choose at least one thing for the pack.');
        }
        $zip = new Zip();
        $zip->add(self::ABOUT, json_encode(['format' => self::FORMAT, 'name' => $name, 'about' => self::line($about, 300), 'author' => self::line($author, 80), 'made' => gmdate('Y-m-d')], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        foreach ($keys as $key) {
            [$kind, $id] = explode('/', $key, 2);
            if ($kind === 'fields') {
                $s = $this->app->fields->sets($this->c)[$id];
                $zip->add("fields/$id.yaml", Yaml::dump(($s['own'] ? ['name' => $s['name']] : []) + ($s['own'] || $s['own_totals'] ? ['totals' => $s['totals']] : []) + ['types' => $s['own'] ? $s['types'] : array_intersect_key($s['types'], array_flip($s['changed']))], 5, 2));
            } elseif ($kind === 'tables') {
                $t = $this->app->tables->all($this->c)[$id];
                $zip->add("tables/$id.yaml", Yaml::dump(($t['own'] ? ['name' => $t['name']] : []) + ['entries' => $t['entries']], 4, 2));
            } elseif ($kind === 'ancestries') {
                $zip->add('ancestries.yaml', Yaml::dump(['ancestries' => $this->ancestries()['list']], 4, 2));
            } elseif ($kind === 'templates') {
                $t = $this->app->templates->get($this->c, self::type($id));
                $zip->add("templates/$id.md", self::document($t)->toString());
            } else {
                $t = $this->app->themes->get($this->c, $id);
                $picture = $t['picture'] === '' ? '' : "$id." . pathinfo($t['picture'], PATHINFO_EXTENSION);
                $zip->add("themes/$id.yaml", Yaml::dump(['picture' => $picture] + array_diff_key($t, ['hash' => 1]), 3, 2));
                if ($picture !== '') {
                    $zip->add("themes/$picture", (string) file_get_contents($this->app->themes->picture($this->c, $t['picture'])));
                }
            }
        }
        return $zip;
    }

    // ---- Bringing one in -------------------------------------------------

    /**
     * What is in a pack, and what each thing would mean here.
     *
     * @return array{name:string,about:string,author:string,state:string,left:int,items:list<array{kind:string,name:string,status:string,here:string,lines:list<string>,warning:string,error:string,choices:array<string,string>,choice:string,colours:?array,do:?callable}>}
     */
    public function plan(string $file): array
    {
        $zip = new Unzip($file, self::MOST);
        $names = $zip->names();
        $about = json_decode($zip->read(self::ABOUT, self::TEXT) ?? throw new NoteException(in_array('djevellama.json', $names, true) ? 'This is an exported world, library or campaign, and not a content pack. Import it from the front page.' : 'This is not a content pack from DjevelLama.'), true);
        if (!is_array($about) || !is_int($about['format'] ?? null)) {
            throw new NoteException('The file is damaged, so its contents cannot be read.');
        }
        if ($about['format'] > self::FORMAT) {
            throw new NoteException('This pack comes from a newer version of DjevelLama. Update this site first.');
        }
        $items = [];
        $left = 0;
        foreach (array_keys(self::KINDS) as $kind) {
            foreach ($names as $n) {
                $id = match (true) {
                    $kind === 'ancestries' => $n === 'ancestries.yaml' ? 'all' : null,
                    default => preg_match("#^$kind/([\w-]{1,60})\." . ($kind === 'templates' ? 'md' : 'yaml') . '$#D', $n, $m) ? $m[1] : null,
                };
                if ($id === null) {
                    continue;
                }
                if (!$this->takes($kind)) {
                    $left++;
                    continue;
                }
                if (count($items) >= self::MAX) {
                    throw new NoteException('The pack has more than ' . self::MAX . ' things in it.');
                }
                $item = ['kind' => self::KINDS[$kind], 'name' => $id, 'status' => 'new', 'here' => '', 'lines' => [], 'warning' => '', 'error' => '', 'hash' => '', 'choices' => [], 'choice' => 'skip', 'colours' => null, 'do' => null];
                try {
                    $raw = $zip->read($n, self::TEXT) ?? throw new NoteException('It is damaged or too large.');
                    $item = $this->{$kind}($id, mb_check_encoding($raw, 'UTF-8') ? $raw : throw new NoteException('It is not saved as UTF-8.'), $zip) + $item;
                } catch (NoteException $e) {
                    $item['error'] = $e->getMessage();
                }
                $items[] = $item;
            }
        }
        if (!$items) {
            throw new NoteException($left ? 'This pack has only random tables, ancestries or themes, which a rules library does not have.' : 'This pack is empty.');
        }
        return ['name' => self::line($about['name'] ?? '', 80) ?: 'Content pack', 'about' => self::line($about['about'] ?? '', 300), 'author' => self::line($about['author'] ?? '', 80), 'left' => $left, 'items' => $items,
            'state' => sha1(json_encode(array_map(fn ($i) => [$i['kind'], $i['name'], $i['status'], $i['hash'], $i['warning']], $items), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE))];
    }

    /** @param array<array-key,mixed> $choices by the number of the item @return array{int,list<string>} how many were added, and what went wrong */
    public function run(array $plan, array $choices): array
    {
        $n = 0;
        $wrong = [];
        foreach ($plan['items'] as $i => $item) {
            $how = is_string($choices[$i] ?? null) ? $choices[$i] : 'skip';
            if ($how === 'skip' || $item['do'] === null || !isset($item['choices'][$how])) {
                continue;
            }
            try {
                ($item['do'])($how);
                $n++;
            } catch (NoteException $e) {
                $wrong[] = "{$item['name']}: {$e->getMessage()}";
            }
        }
        return [$n, $wrong];
    }

    private function fields(string $id, string $raw): array
    {
        $new = Fields::fromFile($raw);
        $sets = $this->app->fields->sets($this->c);
        $ready = isset(Systems::all()[$id]);
        if (!$ready && $new['name'] === '') {
            throw new NoteException('It belongs to a game system that this version of DjevelLama does not have.');
        }
        $here = $ready || (preg_match('/^own-[0-9a-f]{8}$/D', $id) && isset($sets[$id])) ? $id : array_find_key($sets, fn ($s) => $s['own'] && Fields::key($s['name']) === Fields::key($new['name']));
        $now = $here === null ? null : $sets[$here];
        $types = $new['types'] + ($ready ? $now['types'] : []);
        $totals = $new['totals'] ?? $now['totals'] ?? [];
        $put = ['name' => $new['name'], 'totals' => $totals, 'types' => $types];
        if ($ready) { // only what differs from the ready-made one
            $put = ($new['totals'] !== null || $now['own_totals'] ? ['totals' => $totals] : []) + ['types' => array_intersect_key($types, array_flip([...$now['changed'], ...array_map(strval(...), array_keys($new['types']))]))];
        }
        $shown = $now === null ? [] : self::shown($now['types'], $types);
        $touched = $now !== null && ($now['own'] || $now['error'] !== '' || array_any($now['changed'], fn ($t) => isset($new['types'][$t]) && $new['types'][$t] !== $now['types'][$t]) || ($now['own_totals'] && $new['totals'] !== null && $now['totals'] !== $new['totals']));
        $lines = [];
        foreach ($new['types'] as $type => $groups) {
            foreach ($groups as $g) {
                $lines[] = Types::plural($type) . ', ' . $g['name'] . ($g['open'] ? '' : ' (hidden)') . ': ' . implode(', ', $g['fields']);
            }
        }
        $store = $this->app->fields;
        return $this->compared($now !== null && $now['error'] === '' && $now['types'] == $types && $now['totals'] === $totals, $touched, $now === null ? '' : $now['name'], $now['hash'] ?? '', !$ready) + [
            'name' => $ready ? "Changes to {$sets[$id]['name']}" : $new['name'], 'lines' => $lines,
            'warning' => $shown ? 'Players will see these fields, which are hidden now: ' . implode(', ', $shown) . '.' : '',
            'do' => fn (string $how) => match (true) {
                $how === 'copy' || $here === null => $store->put($this->c, $how !== 'copy' && preg_match('/^own-[0-9a-f]{8}$/D', $id) ? $id : 'own-' . bin2hex(random_bytes(4)), ['name' => self::free($new['name'], array_column($store->sets($this->c), 'name'), Fields::key(...))] + $put, ''),
                default => $store->put($this->c, (string) $here, $put, $now['hash']),
            }];
    }

    /** @return list<string> the fields that are hidden now and would not be */
    private static function shown(array $now, array $new): array
    {
        $out = [];
        foreach ($new as $type => $groups) {
            $hidden = array_map(Fields::key(...), array_merge([], ...array_column(array_filter($now[$type] ?? [], fn ($g) => !$g['open']), 'fields')));
            foreach ($groups as $g) {
                array_push($out, ...$g['open'] ? array_filter($g['fields'], fn ($f) => in_array(Fields::key($f), $hidden, true)) : []);
            }
        }
        return array_values(array_unique($out));
    }

    private function tables(string $id, string $raw): array
    {
        $new = TableStore::fromFile($id, $raw);
        $all = $this->app->tables->all($this->c);
        $own = $new['name'] !== '';
        $here = $own ? array_find_key($all, fn ($t) => Roller::key($t['name']) === Roller::key($new['name'])) : $id;
        $now = $here === null ? null : $all[$here];
        $text = implode("\n", $new['entries']);
        $store = $this->app->tables;
        return $this->compared($now !== null && $now['entries'] === $new['entries'], $now !== null && ($own || $now['changed']), $now['name'] ?? '', $now['hash'] ?? '', $own) + [
            'name' => $own ? $new['name'] : "Changes to {$now['name']}", 'lines' => $new['entries'],
            'do' => function (string $how) use ($store, $new, $now, $here, $text, $all): void {
                $here === null || $how === 'copy' ? $store->create($this->c, self::free($new['name'], array_column($all, 'name'), Roller::key(...)), $text) : $store->save($this->c, (string) $here, $now['name'], $text, $now['hash']);
            }];
    }

    private function ancestries(string $id = '', string $raw = ''): array
    {
        $now = $this->app->tables->ancestries($this->c, $this->app->db->value('SELECT game_system FROM {worlds} WHERE id = ?', [$this->c['world_id']]));
        if ($id === '') {
            return $now;
        }
        $new = TableStore::ancestriesFromFile($raw);
        $have = array_map(fn ($a) => Roller::key($a['name']), $now['list']);
        $more = array_values(array_filter($new, fn ($a) => !in_array(Roller::key($a['name']), $have, true)));
        $save = fn (array $list) => $this->app->tables->saveAncestries($this->c, array_map(fn ($a) => array_map(fn ($v) => is_array($v) ? implode(',', $v) : (string) $v, $a), $list), $now['hash']);
        $item = $this->compared($now['error'] === '' && $now['list'] == $new, $now['changed'], 'the ancestries here', $now['hash'], false);
        if ($more && $item['status'] !== 'same') {
            $item['choices'] = ['skip' => $item['choices']['skip'], 'merge' => 'Add the ' . count($more) . ' that are missing'] + $item['choices'];
        }
        return $item + ['name' => 'Ancestries and their names', 'lines' => array_map(fn ($a) => $a['name'] . ': ' . implode(', ', [...$a['female'], ...$a['male'], ...$a['any'], ...$a['family']]), $new),
            'do' => fn (string $how) => $save($how === 'merge' ? [...$now['list'], ...$more] : $new)];
    }

    private function templates(string $id, string $raw): array
    {
        $type = self::type($id);
        $doc = Document::parse($raw);
        $new = ['body' => str_replace("\r\n", "\n", $doc->body), 'properties' => $doc->propertyLines(), 'tags' => implode(', ', $doc->list('tags'))];
        $now = $this->app->templates->get($this->c, $type);
        return $this->compared($now['error'] === '' && array_intersect_key($now, $new) == $new, $now['own'], 'the one here', $now['hash'], false) + [
            'name' => Types::plural($type), 'lines' => array_values(array_filter([$new['tags'] === '' ? '' : "Tags: {$new['tags']}", ...explode("\n", $new['properties']), ...explode("\n", $new['body'])], fn ($l) => trim($l) !== '')),
            'do' => fn () => $this->app->templates->save($this->c, $type, $new, $now['hash'])];
    }

    private function themes(string $id, string $raw, Unzip $zip): array
    {
        $data = TableStore::yaml($raw);
        $new = ThemeMaker::clean($data, ThemeMaker::from(Themes::PLAIN));
        $name = self::line($data['name'] ?? '', 60) ?: $id;
        $upload = null;
        if (is_string($data['picture'] ?? null) && $data['picture'] !== '') {
            $picture = preg_match('/^[\w-]+\.(?:jpg|png|webp)$/D', $data['picture']) ? $zip->read("themes/{$data['picture']}", self::PICTURE) : null;
            $upload = ThemeStore::cleaned($picture ?? throw new NoteException('Its picture is missing, damaged or too large.'));
        }
        $all = $this->app->themes->all($this->c);
        $here = array_find_key($all, fn ($t) => mb_strtolower($t['name']) === mb_strtolower($name));
        $now = $here === null ? null : $all[$here];
        $file = $now === null || $now['picture'] === '' ? null : $this->app->themes->picture($this->c, $now['picture']);
        $same = $now !== null && array_diff_key($now, ['hash' => 1, 'picture' => 1, 'name' => 1]) == array_diff_key($new, ['picture' => 1, 'name' => 1]) && ($file === null ? null : sha1_file($file)) === ($upload === null ? null : sha1($upload[0]));
        return $this->compared($same, $now !== null, $now['name'] ?? '', $now['hash'] ?? '', true) + [
            'name' => $name, 'lines' => ['Headings in ' . ThemeMaker::FONTS[$new['headings']][0], ...$upload === null ? [] : ['With a background picture']], 'colours' => $new[$new['mode'] === 'dark' ? 'dark' : 'light'],
            'warning' => implode(' ', ThemeMaker::warnings(['picture' => $upload === null ? '' : 'x'] + $new)),
            'do' => fn (string $how) => $here === null || $how === 'copy' ? $this->app->themes->save($this->c, null, $new, self::free($name, array_column($all, 'name'), mb_strtolower(...)), '', $upload, false)
                : $this->app->themes->save($this->c, (string) $here, $new, $now['name'], $now['hash'], $upload, $upload === null)];
    }

    /** What can be done with a thing, compared with what the world has. Nothing of its own is replaced unless that is chosen. */
    private function compared(bool $same, bool $mine, string $here, string $hash, bool $copies): array
    {
        $status = $same ? 'same' : ($mine ? 'differs' : 'new');
        return ['status' => $status, 'here' => $here, 'hash' => $hash, 'choices' => match ($status) {
            'same' => [],
            'new' => ['skip' => 'Leave it out', 'add' => $here === '' ? 'Add it' : 'Use it instead of the ready-made'],
            'differs' => ['skip' => 'Keep what is here', 'replace' => 'Replace what is here'] + ($copies ? ['copy' => 'Add it beside, with another name'] : []),
        }, 'choice' => $status === 'new' ? 'add' : 'skip'];
    }

    private function takes(string $kind): bool
    {
        return !$this->c['is_library'] || in_array($kind, self::LIBRARY, true);
    }

    /** A name that nothing has. @param list<string> $taken */
    private static function free(string $name, array $taken, callable $key): string
    {
        $taken = array_map($key, $taken);
        for ($try = $name, $i = 2; in_array($key($try), $taken, true); $i++) {
            $try = mb_substr($name, 0, 54) . " ($i)";
        }
        return $try;
    }

    private static function type(string $folder): string
    {
        return array_find(array_keys(Types::ALL), fn ($t) => Types::folder($t) === $folder) ?? throw new NoteException('This version of DjevelLama has no such type of note.');
    }

    private static function document(array $t): Document
    {
        return new Document(array_filter(['tags' => (new Document(['tags' => $t['tags']], ''))->list('tags'), 'properties' => Document::readProperties($t['properties'])]), $t['body']);
    }

    private static function line(mixed $v, int $most): string
    {
        return is_scalar($v) ? mb_substr(trim(preg_replace('/[\s\x00-\x1f\x7f]+/u', ' ', (string) $v) ?? ''), 0, $most) : '';
    }
}
