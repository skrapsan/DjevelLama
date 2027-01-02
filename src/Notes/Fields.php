<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

use DjevelLama\Db;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Sets of fields for the notes of a game system. The ready-made ones are in Systems. A world's own sets, and its
 * changes to the ready-made ones, are files in its .fields folder.
 *
 * Notes keep what is written in the fields by the names of the system and the field. Who can see it is decided by the
 * group the field is in right now, so the index has a key for each field, and ruler() tells Viewer what it needs.
 */
final class Fields
{
    public const ID = '[a-z0-9][a-z0-9-]{1,19}';
    private const MAX_NAME = 60;

    /** @var array<string,array> world => sets */
    private array $sets = [];
    /** @var array<string,list<string>> */
    private array $used = [];

    public function __construct(private Db $db, private WorldFiles $files)
    {
    }

    /** How the names of systems and fields are compared. */
    public static function key(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name) ?? ''));
    }

    /** Stands for a field in the index. No secret can have such a key. */
    public static function fieldKey(string $system, string $type, string $field): string
    {
        return '~' . substr(sha1("$system|$type|" . self::key($field)), 0, 11);
    }

    /** What a hidden group is revealed by, like the key of a secret. A group with a new name is a new group, and hidden. */
    public static function groupKey(string $system, string $type, string $group): string
    {
        return '+' . substr(sha1("$system|$type|" . self::key($group)), 0, 11);
    }

    /** The number to sort by: the first one in the text. 1/4 is a quarter, but 7/10 is 7, since that is how health is written. */
    public static function number(string $value): ?float
    {
        $value = strtr($value, ['−' => '-', '½' => '1/2', '¼' => '1/4', '⅛' => '1/8', '⅓' => '1/3']);
        if (!preg_match('~(?<![\w.])(-?)(\d{1,3}(?:,\d{3})+|\d+)(\.\d+)?(?:/(\d+))?~u', $value, $m) && !preg_match('~()(\d+)(\.\d+)?~', $value, $m)) {
            return null;
        }
        $n = (float) (str_replace(',', '', $m[2]) . ($m[3] ?? ''));
        if ($n > 1e15) {
            return null;
        }
        if ($n === 1.0 && (int) ($m[4] ?? 0) > 0) {
            $n = 1 / (int) $m[4];
        }
        return $m[1] === '-' ? -$n : $n;
    }

    /**
     * Every set this world can use, the ready-made ones first.
     *
     * @return array<string,array{name:string,own:bool,changed:list<string>,totals:list<string>,own_totals:bool,types:array<string,list<array{name:string,open:bool,fields:list<string>}>>,hash:string,error:string}>
     */
    public function sets(array $c): array
    {
        return $this->sets[$c['world_slug']] ??= $this->load($c);
    }

    private function load(array $c): array
    {
        $sets = array_map(fn ($s) => $s + ['own_totals' => false, 'own' => false, 'changed' => [], 'hash' => '', 'error' => ''], Systems::all());
        foreach (glob(addcslashes($this->files->dir($c), '\\*?[') . '/.fields/*.yaml') ?: [] as $file) {
            $id = basename($file, '.yaml');
            if (!preg_match('/^' . self::ID . '$/D', $id)) {
                continue;
            }
            $raw = (string) file_get_contents($file);
            $set = $sets[$id] ?? ['name' => $id, 'own' => true, 'totals' => [], 'own_totals' => false, 'changed' => [], 'types' => []];
            $set['hash'] = sha1($raw);
            $set['error'] = '';
            try {
                $data = mb_check_encoding($raw, 'UTF-8') ? Yaml::parse($raw) : throw new NoteException('The file is not saved as UTF-8.');
                if (!is_array($data) || !is_array($data['types'] ?? null)) {
                    throw new NoteException('It has no “types”.');
                }
                foreach ($data['types'] as $type => $groups) {
                    if (is_string($type) && Types::valid($type)) {
                        $set['types'][$type] = self::read(is_array($groups) ? $groups : []);
                        $set['changed'][] = $type;
                    }
                }
                if (is_array($data['totals'] ?? null)) {
                    $set['totals'] = array_values(array_filter($data['totals'], 'is_string'));
                    $set['own_totals'] = true;
                }
                if ($set['own'] && is_string($data['name'] ?? null) && trim($data['name']) !== '') {
                    $set['name'] = mb_substr(trim($data['name']), 0, self::MAX_NAME);
                }
            } catch (ParseException | NoteException $e) {
                // Guessing which fields are open could show a secret, so nothing is a field until the file is mended.
                $set['error'] = $e->getMessage();
                $set['types'] = [];
            }
            $sets[$id] = $set;
        }
        $own = array_filter($sets, fn ($s) => $s['own']);
        uasort($own, fn ($a, $b) => strcasecmp($a['name'], $b['name']));
        return array_diff_key($sets, $own) + $own;
    }

    /** Groups from a file that people may have written by hand. Anything but a clear "open: true" is hidden. */
    private static function read(array $groups): array
    {
        $out = [];
        $seen = ['group' => [], 'field' => []];
        $take = function (string $what, mixed $name) use (&$seen): ?string {
            $name = is_scalar($name) ? trim((string) $name) : '';
            $key = self::key($name);
            if ($key === '' || mb_strlen($name) > self::MAX_NAME || isset($seen[$what][$key])) {
                return null;
            }
            $seen[$what][$key] = true;
            return $name;
        };
        foreach ($groups as $g) {
            $name = is_array($g) ? $take('group', $g['name'] ?? '') : null;
            if ($name !== null) {
                $fields = array_values(array_filter(array_map(fn ($f) => $take('field', $f), is_array($g['fields'] ?? null) ? $g['fields'] : []), fn ($f) => $f !== null));
                $out[] = ['name' => $name, 'open' => ($g['open'] ?? false) === true, 'fields' => $fields];
            }
        }
        return $out;
    }

    /**
     * The systems that count here. In a campaign it is its own, and in a rules library that of the library. In the world, and the main part of its wiki, it is the
     * world's and those of all its campaigns.
     *
     * @return list<string> ids of sets that exist
     */
    public function used(array $c): array
    {
        return $this->used["{$c['world_id']}/{$c['id']}"] ??= array_values(array_intersect(array_map('strval', array_keys($this->sets($c))),
            array_column((int) $c['id'] !== 0 && !($c['is_library'] ?? false) ? $this->db->all('SELECT game_system FROM {campaigns} WHERE id = ? AND world_id = ?', [$c['id'], $c['world_id']])
                : $this->db->all('SELECT game_system FROM {worlds} WHERE id = ? UNION SELECT game_system FROM {campaigns} WHERE world_id = ?', [$c['world_id'], $c['world_id']]), 'game_system')));
    }

    /**
     * Tells Viewer about the fields that count here: '' for one in an open group, or else the key its group is revealed by.
     * A field it does not know is hidden.
     */
    public function ruler(array $c): \Closure
    {
        $rules = null;
        return function (string $fieldKey) use ($c, &$rules): ?string {
            if ($rules === null) {
                $rules = [];
                foreach ($this->used($c) as $id) {
                    foreach ($this->sets($c)[$id]['types'] as $type => $groups) {
                        foreach ($groups as $g) {
                            $rules += array_fill_keys(array_map(fn ($f) => self::fieldKey($id, $type, $f), $g['fields']), $g['open'] ? '' : self::groupKey($id, $type, $g['name']));
                        }
                    }
                }
            }
            return $rules[$fieldKey] ?? null;
        };
    }

    /** @return list<string> the keys of the hidden groups that a note of this type has here, for checking reveal requests */
    public function groupKeys(array $c, string $type): array
    {
        $keys = [];
        foreach ($this->used($c) as $id) {
            foreach ($this->sets($c)[$id]['types'][$type] ?? [] as $g) {
                if (!$g['open']) {
                    $keys[] = self::groupKey($id, $type, $g['name']);
                }
            }
        }
        return $keys;
    }

    /** Whether notes of this type have any fields here. */
    public function has(array $c, string $type): bool
    {
        return array_any($this->used($c), fn ($id) => ($this->sets($c)[$id]['types'][$type] ?? []) !== []);
    }

    /** Puts a note's values under the groups of a set. What no field has is left over. @return array{list<array{name:string,open:bool,fields:array<string,string>}>,array<string,string>} */
    public static function arrange(array $groups, array $values): array
    {
        $names = [];
        foreach ($values as $name => $v) {
            $names[self::key((string) $name)] = (string) $name;
        }
        foreach ($groups as &$g) {
            $fields = [];
            foreach ($g['fields'] as $f) {
                $name = $names[self::key($f)] ?? null;
                $fields[$f] = $name === null ? '' : $values[$name];
                if ($name !== null) {
                    unset($values[$name]);
                }
            }
            $g['fields'] = $fields;
        }
        return [$groups, $values];
    }

    /** Puts what was written in a form into a note's own values. An empty value removes the field. */
    public static function merge(array $old, array $new): array
    {
        foreach ($new as $system => $fields) {
            foreach ($fields as $name => $v) {
                foreach (array_keys($old[$system] ?? []) as $had) {
                    if ($had !== $name && self::key((string) $had) === self::key((string) $name)) {
                        unset($old[$system][$had]);
                    }
                }
                if ($v === '') {
                    unset($old[$system][$name]);
                } else {
                    $old[$system][$name] = $v;
                }
            }
        }
        return array_filter($old);
    }

    /** The fields of the note form. @return array<string,array<string,string>> */
    public static function fromForm(mixed $post): array
    {
        $out = [];
        foreach (is_array($post) ? $post : [] as $system => $fields) {
            if (!preg_match('/^' . self::ID . '$/D', (string) $system) || !is_array($fields)) {
                continue;
            }
            foreach ($fields as $name => $v) {
                $name = trim(rawurldecode((string) $name));
                if ($name !== '' && mb_check_encoding($name, 'UTF-8') && mb_strlen($name) <= 200 && is_string($v) && mb_check_encoding($v, 'UTF-8')) {
                    $out[$system][$name] = trim(preg_replace('/\s*\R\s*/u', ' ', $v));
                }
            }
        }
        return $out;
    }

    // ---- Changing the sets ---------------------------------------------

    /** @return string the id of the new set */
    public function create(array $c, string $name, string $copy): string
    {
        $name = $this->checkName($c, $name, '');
        $from = $this->sets($c)[$copy] ?? ['types' => [], 'totals' => []];
        return $this->files->locked($c, function () use ($c, $name, $from): string {
            $id = 'own-' . bin2hex(random_bytes(4));
            $this->write($c, $id, ['name' => $name, 'totals' => $from['totals'], 'types' => $from['types']]);
            return $id;
        });
    }

    public function rename(array $c, string $id, string $name, string $baseHash): void
    {
        $name = $this->checkName($c, $name, $id);
        $this->change($c, $id, $baseHash, fn (array $set) => ['name' => $name] + $set);
    }

    /** The values stay in the notes, where only game masters see them. */
    public function delete(array $c, string $id): void
    {
        $this->files->locked($c, function () use ($c, $id): void {
            if ($this->db->value('SELECT 1 FROM {campaigns} WHERE world_id = ? AND game_system = ? UNION SELECT 1 FROM {worlds} WHERE id = ? AND game_system = ?', [$c['world_id'], $id, $c['world_id'], $id])) {
                throw new NoteException('This set is in use. Choose another game system for the world and its campaigns first.');
            }
            WorldFiles::trash($this->files->dir($c), ".fields/$id.yaml");
            unset($this->sets[$c['world_slug']]);
        });
    }

    /** @param ?list<array{name:string,open:bool,fields:string}> $groups with one field on each line. Null goes back to the ready-made ones. */
    public function saveType(array $c, string $id, string $type, ?array $groups, string $baseHash): void
    {
        $groups = $groups === null ? null : self::check($groups);
        $this->change($c, $id, $baseHash, function (array $set) use ($type, $groups): array {
            if ($groups === null) {
                unset($set['types'][$type]);
            } else {
                $set['types'][$type] = $groups;
            }
            return $set;
        });
    }

    /** @param list<string> $fields those of opponents to add up in encounters */
    public function saveTotals(array $c, string $id, array $fields, string $baseHash): void
    {
        $this->change($c, $id, $baseHash, fn (array $set) => ['totals' => array_values(array_intersect(self::fieldsOf($this->sets($c)[$id], 'opponent'), $fields))] + $set);
    }

    /** @return list<string> */
    public static function fieldsOf(array $set, string $type): array
    {
        return array_merge([], ...array_column($set['types'][$type] ?? [], 'fields'));
    }

    private function change(array $c, string $id, string $baseHash, callable $change): void
    {
        $this->files->locked($c, function () use ($c, $id, $baseHash, $change): void {
            unset($this->sets[$c['world_slug']]);
            $set = $this->sets($c)[$id] ?? throw new NoteException('This set no longer exists.');
            if ($set['error'] !== '') {
                throw new NoteException("The file for this set cannot be read, so it cannot be changed here. {$set['error']}");
            }
            if ($set['hash'] !== $baseHash) {
                throw new NoteException('Someone else changed this set while you were editing. Copy your text, open the page again and add your changes.');
            }
            // Of a ready-made set only what differs is kept, so the rest follows new versions of DjevelLama.
            $set = $change(['name' => $set['name'], ...$set['own_totals'] ? ['totals' => $set['totals']] : [], 'types' => $set['own'] ? $set['types'] : array_intersect_key($set['types'], array_flip($set['changed']))]);
            if (!isset(Systems::all()[$id])) {
                $this->write($c, $id, $set);
            } elseif ($set['types'] === [] && !isset($set['totals'])) {
                WorldFiles::trash($this->files->dir($c), ".fields/$id.yaml");
            } else {
                $this->write($c, $id, array_diff_key($set, ['name' => 1]));
            }
            unset($this->sets[$c['world_slug']]);
        });
    }

    /** A set from a content pack. @return array{name:string,types:array,totals:?list<string>} the name is empty for changes to a ready-made one */
    public static function fromFile(string $raw): array
    {
        try {
            $data = Yaml::parse($raw);
        } catch (ParseException $e) {
            throw new NoteException('Its file cannot be read.');
        }
        $out = ['name' => is_array($data) && is_scalar($data['name'] ?? null) ? mb_substr(trim(preg_replace('/[\s\x00-\x1f\x7f]+/u', ' ', (string) $data['name']) ?? ''), 0, self::MAX_NAME) : '', 'types' => [], 'totals' => null];
        foreach (is_array($data) && is_array($data['types'] ?? null) ? $data['types'] : throw new NoteException('It has no “types”.') as $type => $groups) {
            if (is_string($type) && Types::valid($type)) {
                $out['types'][$type] = self::check(array_map(fn ($g) => ['fields' => implode("\n", $g['fields'])] + $g, self::read(is_array($groups) ? $groups : [])));
            }
        }
        if (is_array($data['totals'] ?? null)) {
            $out['totals'] = array_values(array_filter($data['totals'], 'is_string'));
        }
        return $out;
    }

    /** Adds a set or puts it in the place of one, as it is now. @param string $baseHash empty if there should be none */
    public function put(array $c, string $id, array $set, string $baseHash): void
    {
        if (!isset(Systems::all()[$id])) {
            $set = ['name' => $this->checkName($c, $set['name'], $id)] + $set;
        }
        $this->files->locked($c, function () use ($c, $id, $set, $baseHash): void {
            unset($this->sets[$c['world_slug']]);
            if (($this->sets($c)[$id]['hash'] ?? '') !== $baseHash) {
                throw new NoteException('Someone else changed this set at the same time.');
            }
            $this->write($c, $id, array_diff_key($set, isset(Systems::all()[$id]) ? ['name' => 1] : []));
        });
    }

    private function write(array $c, string $id, array $set): void
    {
        WorldFiles::write($this->files->dir($c) . "/.fields/$id.yaml", Yaml::dump($set, 5, 2));
        unset($this->sets[$c['world_slug']]);
    }

    private function checkName(array $c, string $name, string $id): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        if ($name === '' || mb_strlen($name) > self::MAX_NAME) {
            throw new NoteException('Give the set a name of 1 to ' . self::MAX_NAME . ' characters.');
        }
        foreach ($this->sets($c) as $other => $s) {
            if ((string) $other !== $id && self::key($s['name']) === self::key($name)) {
                throw new NoteException("There is already a set called “{$s['name']}”.");
            }
        }
        return $name;
    }

    /** @throws NoteException that explains what is wrong with the groups in the form */
    private static function check(array $groups): array
    {
        $out = [];
        $seen = ['group' => [], 'field' => []];
        $once = function (string $what, string $name) use (&$seen): string {
            if (mb_strlen($name) > self::MAX_NAME) {
                throw new NoteException("“{$name}” is too long. Names can have up to " . self::MAX_NAME . ' characters.');
            }
            if (isset($seen[$what][self::key($name)])) {
                throw new NoteException("There are two " . ($what === 'group' ? 'groups' : 'fields') . " called “{$name}”. Each needs a name of its own.");
            }
            $seen[$what][self::key($name)] = true;
            return $name;
        };
        foreach ($groups as $g) {
            $lines = array_values(array_filter(array_map(fn ($l) => trim(preg_replace('/\s+/u', ' ', $l) ?? ''), preg_split('/\R/u', $g['fields']) ?: []), fn ($l) => $l !== ''));
            $name = trim(preg_replace('/\s+/u', ' ', $g['name']) ?? '');
            if ($lines === []) {
                continue;
            }
            if ($name === '') {
                throw new NoteException("Give the group with “{$lines[0]}” a name.");
            }
            $out[] = ['name' => $once('group', $name), 'open' => $g['open'], 'fields' => array_map(fn ($l) => $once('field', $l), $lines)];
        }
        if (count($seen['field']) > 200) {
            throw new NoteException('A type can have up to 200 fields.');
        }
        return $out;
    }
}
