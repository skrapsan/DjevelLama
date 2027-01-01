<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

/**
 * The opponents in an encounter: how many, and the name of a note, which is found like a link. In the file it is a list
 * of `note` and `count`. Only game masters see it, since it tells what waits for the players.
 */
final class Encounter
{
    private const MOST = 100;
    private const MANY = 999;

    /** @return list<array{note:string,count:int}> from a file that people may have written by hand */
    public static function read(array $meta): array
    {
        $out = [];
        foreach (is_array($meta['opponents'] ?? null) ? $meta['opponents'] : [] as $o) {
            $name = is_array($o) ? $o['note'] ?? null : $o;
            $name = is_scalar($name) ? self::name((string) $name) : '';
            if ($name !== '') {
                $count = is_array($o) && is_int($o['count'] ?? null) ? $o['count'] : 1;
                $out[] = ['note' => $name, 'count' => max(1, min(self::MANY, $count))];
            }
        }
        return array_slice($out, 0, self::MOST);
    }

    /** @return list<array{note:string,count:string}> what is written in the form, without empty rows */
    public static function fromForm(mixed $names, mixed $counts): array
    {
        $out = [];
        foreach (is_array($names) ? $names : [] as $i => $name) {
            $count = is_array($counts) && is_string($counts[$i] ?? null) ? trim($counts[$i]) : '';
            if (is_string($name) && mb_check_encoding($name, 'UTF-8') && trim($name) !== '') {
                $out[] = ['note' => trim($name), 'count' => $count === '' ? '1' : $count];
            }
        }
        return $out;
    }

    /** @param list<array{note:string,count:string}> $rows from fromForm() @return list<array{note:string,count:int}> */
    public static function check(array $rows): array
    {
        if (count($rows) > self::MOST) {
            throw new NoteException('An encounter can have up to ' . self::MOST . ' rows of opponents.');
        }
        return array_map(function (array $r): array {
            $name = self::name($r['note']);
            $count = filter_var($r['count'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MANY]]);
            if ($name === '' || mb_strlen($name) > 150) {
                throw new NoteException("“{$r['note']}” cannot be the name of an opponent.");
            }
            return $count === false ? throw new NoteException("Write how many of “{$name}” there are as a number from 1 to " . self::MANY . '.') : ['note' => $name, 'count' => $count];
        }, $rows);
    }

    /** People may write the name as a link. */
    private static function name(string $s): string
    {
        $s = preg_replace('/^\[\[([^\[\]|]+)(?:\|[^\[\]]*)?\]\]$/u', '$1', trim($s)) ?? '';
        return preg_match('/[\[\]|#^\/\\\\]/', $s) ? '' : trim(preg_replace('/\s+/u', ' ', $s) ?? '');
    }
}
