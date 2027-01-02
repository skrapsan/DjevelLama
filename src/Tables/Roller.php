<?php
declare(strict_types=1);

namespace DjevelLama\Tables;

use Random\Randomizer;

/**
 * Rolls on tables. Each line is as likely as the others, unless it ends with * and a number, such as "Low *6".
 *
 * In a line, {2d6+1} rolls dice, {3-12} gives a number between the two, {player} is one of the players of the campaign, {Name} or
 * {Name: Elf} a name, and {Profession}, or the name of any other table, rolls on that. Anything else stays as it is written.
 */
final class Roller
{
    private const DEEPEST = 8;
    private const LONGEST = 1000;
    private int $left = 200;

    /**
     * @param array<string,array{name:string,entries:list<string>}> $tables
     * @param list<array{name:string,weight:int,female:list<string>,male:list<string>,any:list<string>,family:list<string>}> $ancestries
     * @param list<string> $players
     */
    public function __construct(private array $tables, private array $ancestries, private array $players, private Randomizer $dice = new Randomizer())
    {
    }

    /** @return array{string,int} the text of a line, and how likely it is */
    public static function line(string $line): array
    {
        return preg_match('/^(.*\S)\s+\*(\d{1,4})$/Dsu', trim($line), $m) ? [$m[1], max(1, (int) $m[2])] : [trim($line), 1];
    }

    /** What a table gives. A table with nothing in it gives nothing. */
    public function on(string $id, int $depth = 0): string
    {
        $lines = array_map(self::line(...), $this->tables[$id]['entries'] ?? []);
        return $lines ? $this->fill($this->pick($lines), $depth) : '';
    }

    public function ancestry(): string
    {
        return $this->ancestries ? $this->pick(array_map(fn ($a) => [$a['name'], $a['weight']], $this->ancestries)) : '';
    }

    /** A name that suits the ancestry and the gender. What is not in the lists gets one from any of them. */
    public function name(string $ancestry, string $gender): string
    {
        $from = array_values(array_filter($this->ancestries, fn ($a) => self::key($a['name']) === self::key($ancestry))) ?: $this->ancestries;
        if (!$from) {
            return '';
        }
        $a = $this->one($from);
        $first = match (self::key($gender)) {
            'female', 'woman', 'girl', 'f' => [...$a['female'], ...$a['any']],
            'male', 'man', 'boy', 'm' => [...$a['male'], ...$a['any']],
            default => $a['any'] ?: [...$a['female'], ...$a['male']],
        } ?: [...$a['any'], ...$a['female'], ...$a['male']];
        return trim(($first ? $this->one($first) : '') . ' ' . ($a['family'] ? $this->one($a['family']) : ''));
    }

    /** @template T @param non-empty-list<T> $from @return T */
    public function one(array $from): mixed
    {
        return $from[$this->dice->getInt(0, count($from) - 1)];
    }

    /** @param non-empty-list<array{string,int}> $lines */
    private function pick(array $lines): string
    {
        $n = $this->dice->getInt(1, array_sum(array_column($lines, 1)));
        foreach ($lines as [$text, $weight]) {
            if (($n -= $weight) <= 0) {
                return $text;
            }
        }
        return $lines[0][0];
    }

    private function fill(string $text, int $depth): string
    {
        $text = preg_replace_callback('/(?<!\{)\{([^{}]{1,80})\}(?!\})/u', fn ($m) => $this->value(trim($m[1]), $depth) ?? $m[0], $text) ?? $text;
        return mb_substr($text, 0, self::LONGEST);
    }

    private function value(string $what, int $depth): ?string
    {
        if (--$this->left < 0) {
            return null;
        }
        if (preg_match('/^(\d{0,2})d(\d{1,3})(?:\s*([-+])\s*(\d{1,3}))?$/Di', $what, $m) && (int) $m[2] > 0) {
            $sum = 0;
            for ($i = $m[1] === '' ? 1 : (int) $m[1]; $i > 0; $i--) {
                $sum += $this->dice->getInt(1, (int) $m[2]);
            }
            return (string) ($sum + (int) (($m[3] ?? '') . ($m[4] ?? '0')));
        }
        if (preg_match('/^(\d{1,6})\s*[-–]\s*(\d{1,6})$/Du', $what, $m)) {
            return (string) $this->dice->getInt(min((int) $m[1], (int) $m[2]), max((int) $m[1], (int) $m[2]));
        }
        $key = self::key($what);
        if ($key === 'player') {
            return $this->players ? $this->one($this->players) : 'one of the characters';
        }
        if ($key === 'ancestry') {
            return $this->ancestry();
        }
        if ($key === 'name' || str_starts_with($key, 'name:')) {
            return $this->name($key === 'name' ? $this->ancestry() : substr($key, 5), '');
        }
        $id = array_find_key($this->tables, fn ($t) => self::key($t['name']) === $key);
        return $id === null || $depth >= self::DEEPEST ? null : $this->on((string) $id, $depth + 1);
    }

    public static function key(string $s): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s) ?? ''));
    }
}
