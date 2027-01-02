<?php
declare(strict_types=1);

namespace DjevelLama\Tables;

use DjevelLama\Notes\NoteException;

/**
 * How many monsters of each kind an encounter has, such as "Elite and guards = 1 elite, players-2 standard".
 * The count is a number, or the number of players with sums after it, which are done from left to right and rounded up.
 */
final class Mix
{
    public const KINDS = ['solo' => 'Solo', 'elite' => 'Elite', 'standard' => 'Standard', 'minion' => 'Minion'];

    /** @return array{name:string,parts:list<array{kind:string,count:int}>} without kinds there are none of */
    public static function read(string $line, int $players): array
    {
        [$name, $parts] = array_map('trim', explode('=', $line, 2)) + [1 => ''];
        $out = [];
        foreach (explode(',', $parts === '' ? $name : $parts) as $part) {
            if (!preg_match('~^(players?|\d{1,3})((?:\s*[-+*/x×]\s*\d{1,3})*)\s+(solo|elite|standard|minion|mook)s?(?: monsters?)?$~iu', trim($part), $m)) {
                throw new NoteException('“' . trim($part) . '” is not a count and a kind. Write for example “1 elite, players-2 standard”. The kinds are solo, elite, standard and minion.');
            }
            $n = ctype_digit($m[1]) ? (float) $m[1] : (float) $players;
            preg_match_all('~([-+*/x×])\s*(\d+)~u', $m[2], $steps, PREG_SET_ORDER);
            foreach ($steps as [, $sign, $by]) {
                $n = match ($sign) { '+' => $n + (int) $by, '-' => $n - (int) $by, '/' => $n / max(1, (int) $by), default => $n * (int) $by };
            }
            $kind = strtolower($m[3]);
            if (($count = (int) min(999, ceil($n))) > 0) {
                $out[] = ['kind' => $kind === 'mook' ? 'minion' : $kind, 'count' => $count];
            }
        }
        return ['name' => $name, 'parts' => $out];
    }
}
