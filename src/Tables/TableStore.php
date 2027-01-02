<?php
declare(strict_types=1);

namespace DjevelLama\Tables;

use DjevelLama\Notes\{NoteException, WorldFiles};
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * The random tables of a world. Its own, and those ready-made ones it has changed, are files in its .tables folder. The
 * ancestries and their names are in one of them. What is not changed follows new versions of DjevelLama.
 */
final class TableStore
{
    public const ID = '[a-z0-9][a-z0-9-]{0,39}';
    private const ANCESTRIES = 'ancestries';
    private const TAKEN = ['player', 'ancestry', 'name'];
    private const MAX_NAME = 60;
    private const MAX_LINE = 500;
    private const MAX_LINES = 1000;
    private const MAX_TABLES = 200;
    private const MAX_ANCESTRIES = 60;

    public function __construct(private WorldFiles $files)
    {
    }

    /** @return array<string,array{name:string,tool:string,long:bool,own:bool,changed:bool,entries:list<string>,hash:string,error:string}> the ready-made ones first */
    public function all(array $c): array
    {
        $all = array_map(fn ($t) => ['name' => $t[0], 'tool' => $t[1], 'long' => $t[2], 'own' => false, 'changed' => false, 'entries' => $t[3], 'hash' => '', 'error' => ''], Defaults::ALL);
        $own = [];
        foreach (glob(addcslashes($this->dir($c), '\\*?[') . '/*.yaml') ?: [] as $file) {
            $id = basename($file, '.yaml');
            if ($id === self::ANCESTRIES || !preg_match('/^' . self::ID . '$/D', $id)) {
                continue;
            }
            [$data, $hash, $error] = $this->read($c, $id);
            $t = $all[$id] ?? ['name' => $id, 'tool' => '', 'long' => true, 'own' => true, 'changed' => false, 'entries' => []];
            if ($error === '') {
                $t['entries'] = array_slice(self::texts($data['entries'] ?? null), 0, self::MAX_LINES);
                $t['name'] = $t['own'] && is_string($data['name'] ?? null) && trim($data['name']) !== '' ? mb_substr(trim($data['name']), 0, self::MAX_NAME) : $t['name'];
            }
            $t = ['hash' => $hash, 'error' => $error, 'changed' => !$t['own']] + $t;
            $t['own'] ? $own[$id] = $t : $all[$id] = $t;
        }
        uasort($own, fn ($a, $b) => strcasecmp($a['name'], $b['name']));
        return $all + $own;
    }

    /** @param ?string $system the game system of the world @return array{list:list<array>,changed:bool,hash:string,error:string} */
    public function ancestries(array $c, ?string $system): array
    {
        [$data, $hash, $error] = $this->read($c, self::ANCESTRIES);
        if ($hash === '' || $error !== '') {
            return ['list' => Names::for($system), 'changed' => $hash !== '', 'hash' => $hash, 'error' => $error];
        }
        return ['list' => self::readAncestries($data), 'changed' => true, 'hash' => $hash, 'error' => ''];
    }

    /** @return list<array> from a file that people may have written by hand */
    private static function readAncestries(array $data): array
    {
        $list = [];
        foreach (is_array($data['ancestries'] ?? null) ? $data['ancestries'] : [] as $a) {
            $name = is_array($a) && is_scalar($a['name'] ?? null) ? mb_substr(trim((string) $a['name']), 0, self::MAX_NAME) : '';
            if ($name !== '') {
                $list[] = ['name' => $name, 'weight' => is_int($a['weight'] ?? null) ? max(1, min(9999, $a['weight'])) : 1]
                    + array_map(fn ($k) => self::texts($a[$k] ?? null), ['female' => 'female', 'male' => 'male', 'any' => 'any', 'family' => 'family']);
            }
        }
        return array_slice($list, 0, self::MAX_ANCESTRIES);
    }

    /** A table from a content pack. @return array{name:string,entries:non-empty-list<string>} the name is empty for changes to a ready-made one */
    public static function fromFile(string $id, string $raw): array
    {
        $data = self::yaml($raw);
        $entries = self::lines(implode("\n", self::texts($data['entries'] ?? null)));
        if (!isset($data['name'])) {
            $entries = isset(Defaults::ALL[$id]) ? $entries : throw new NoteException('It changes a ready-made table that this version of DjevelLama does not have.');
            if ($id === 'mix') {
                array_walk($entries, fn ($l) => Mix::read(Roller::line($l)[0], 4));
            }
            return ['name' => '', 'entries' => $entries];
        }
        return ['name' => self::checkName([], is_scalar($data['name']) ? (string) $data['name'] : '', ''), 'entries' => $entries];
    }

    /** The ancestries from a content pack. @return non-empty-list<array> */
    public static function ancestriesFromFile(string $raw): array
    {
        $list = array_filter(self::readAncestries(self::yaml($raw)), fn ($a) => $a['female'] || $a['male'] || $a['any'] || $a['family']);
        return array_values(array_column($list, null, 'name')) ?: throw new NoteException('It has no ancestries with names.');
    }

    public static function yaml(string $raw): array
    {
        try {
            $data = Yaml::parse($raw);
        } catch (ParseException) {
            $data = null;
        }
        return is_array($data) ? $data : throw new NoteException('Its file cannot be read.');
    }

    /** @return string the id of the new table */
    public function create(array $c, string $name, string $lines): string
    {
        $entries = self::lines($lines);
        return $this->files->locked($c, function () use ($c, $name, $entries): string {
            $all = $this->all($c);
            if (count($all) >= self::MAX_TABLES) {
                throw new NoteException('A world can have up to ' . self::MAX_TABLES . ' tables.');
            }
            $name = self::checkName($all, $name, '');
            $base = trim(substr(preg_replace('/[^a-z0-9]+/', '-', strtr(mb_strtolower($name), ['æ' => 'ae', 'ø' => 'o', 'å' => 'a', 'ö' => 'o', 'ä' => 'a', 'ü' => 'u', 'é' => 'e'])) ?? '', 0, 32), '-') ?: 'table';
            for ($id = $base, $i = 2; isset($all[$id]) || $id === self::ANCESTRIES || ctype_digit($id); $i++) {
                $id = "$base-t$i";
            }
            $this->write($c, $id, ['name' => $name, 'entries' => $entries]);
            return $id;
        });
    }

    public function save(array $c, string $id, string $name, string $lines, string $baseHash): void
    {
        $entries = self::lines($lines);
        if ($id === 'mix') {
            array_walk($entries, fn ($l) => Mix::read(Roller::line($l)[0], 4));
        }
        $this->change($c, $id, $baseHash, function (array $t) use ($c, $id, $name, $entries): void {
            $this->write($c, $id, ($t['own'] ? ['name' => self::checkName($this->all($c), $name, $id)] : []) + ['entries' => $entries]);
        });
    }

    /** Deletes a table of the world's own, or goes back to the ready-made one. */
    public function delete(array $c, string $id, string $baseHash): void
    {
        $this->change($c, $id, $baseHash, fn () => WorldFiles::trash($this->files->dir($c), ".tables/$id.yaml"));
    }

    /** @param ?list<array<string,string>> $rows from a form, or null to go back to the ready-made ones */
    public function saveAncestries(array $c, ?array $rows, string $baseHash): void
    {
        $list = [];
        foreach ($rows ?? [] as $r) {
            $name = self::clean($r['name']);
            if ($name === '') {
                continue;
            }
            if (mb_strlen($name) > self::MAX_NAME) {
                throw new NoteException("“{$name}” is too long. Names can have up to " . self::MAX_NAME . ' characters.');
            }
            if (isset($list[Roller::key($name)])) {
                throw new NoteException("There are two called “{$name}”.");
            }
            $names = array_map(fn ($k) => array_values(array_unique(array_filter(array_map(fn ($x) => mb_substr(self::clean($x), 0, self::MAX_NAME), preg_split('/[,\r\n]+/', $r[$k]) ?: []), 'strlen'))),
                ['female' => 'female', 'male' => 'male', 'any' => 'any', 'family' => 'family']);
            if (!$names['female'] && !$names['male'] && !$names['any'] && !$names['family']) {
                throw new NoteException("Write at least one name for “{$name}”, or empty its own name to remove it.");
            }
            $list[Roller::key($name)] = ['name' => $name, 'weight' => max(1, min(9999, (int) $r['weight']))] + array_map(fn ($n) => array_slice($n, 0, self::MAX_LINES), $names);
        }
        if ($rows !== null && !$list) {
            throw new NoteException('Keep at least one ancestry.');
        }
        if (count($list) > self::MAX_ANCESTRIES) {
            throw new NoteException('A world can have up to ' . self::MAX_ANCESTRIES . ' ancestries.');
        }
        $this->files->locked($c, function () use ($c, $rows, $list, $baseHash): void {
            self::same($this->read($c, self::ANCESTRIES)[1], $baseHash);
            $rows === null ? WorldFiles::trash($this->files->dir($c), '.tables/' . self::ANCESTRIES . '.yaml') : $this->write($c, self::ANCESTRIES, ['ancestries' => array_values($list)]);
        });
    }

    private function change(array $c, string $id, string $baseHash, callable $do): void
    {
        $this->files->locked($c, function () use ($c, $id, $baseHash, $do): void {
            $t = $this->all($c)[$id] ?? throw new NoteException('This table no longer exists.');
            self::same($t['hash'], $baseHash);
            $do($t);
        });
    }

    private static function same(string $hash, string $baseHash): void
    {
        if ($hash !== $baseHash) {
            throw new NoteException('Someone else changed this while you were editing. Copy your text, open the page again and add your changes.');
        }
    }

    private static function checkName(array $all, string $name, string $id): string
    {
        $name = self::clean($name);
        if ($name === '' || mb_strlen($name) > self::MAX_NAME || preg_match('/[{}:]/', $name)) {
            throw new NoteException('Give the table a name of 1 to ' . self::MAX_NAME . ' characters, without { } or a colon.');
        }
        foreach ($all as $other => $t) {
            if ((string) $other !== $id && Roller::key($t['name']) === Roller::key($name)) {
                throw new NoteException("There is already a table called “{$t['name']}”.");
            }
        }
        return in_array(Roller::key($name), self::TAKEN, true) ? throw new NoteException("“{$name}” has a meaning of its own in tables. Choose another name.") : $name;
    }

    /** @return non-empty-list<string> */
    private static function lines(string $text): array
    {
        $lines = array_values(array_filter(array_map(self::clean(...), preg_split('/\R/u', $text) ?: []), 'strlen'));
        foreach ($lines as $l) {
            if (mb_strlen($l) > self::MAX_LINE) {
                throw new NoteException('A line can have up to ' . self::MAX_LINE . ' characters. This one is longer: “' . mb_substr($l, 0, 60) . '…”');
            }
        }
        return match (true) {
            !$lines => throw new NoteException('Write at least one line.'),
            count($lines) > self::MAX_LINES => throw new NoteException('A table can have up to ' . self::MAX_LINES . ' lines.'),
            default => $lines,
        };
    }

    private static function clean(string $s): string
    {
        return trim(preg_replace('/[\s\x00-\x1f\x7f]+/u', ' ', $s) ?? '');
    }

    /** @return list<string> from a file that people may have written by hand */
    private static function texts(mixed $list): array
    {
        return array_values(array_filter(array_map(fn ($x) => is_scalar($x) && !is_bool($x) ? mb_substr(self::clean((string) $x), 0, self::MAX_LINE) : '', is_array($list) ? $list : []), 'strlen'));
    }

    /** @return array{array,string,string} what is in the file, a hash that is empty without one, and what is wrong with it */
    private function read(array $c, string $id): array
    {
        $raw = is_file($file = $this->dir($c) . "/$id.yaml") ? (string) file_get_contents($file) : null;
        if ($raw === null) {
            return [[], '', ''];
        }
        try {
            $data = mb_check_encoding($raw, 'UTF-8') ? Yaml::parse($raw) : throw new NoteException('The file is not saved as UTF-8.');
            return is_array($data) ? [$data, sha1($raw), ''] : throw new NoteException('It has no list.');
        } catch (ParseException | NoteException $e) {
            return [[], sha1($raw), $e->getMessage()];
        }
    }

    private function write(array $c, string $id, array $data): void
    {
        WorldFiles::write($this->dir($c) . "/$id.yaml", Yaml::dump($data, 4, 2));
    }

    private function dir(array $c): string
    {
        return $this->files->dir($c) . '/.tables';
    }
}
