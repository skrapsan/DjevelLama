<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

/**
 * Templates hold hints, such as "1. {{What could draw the players here?}}". A line with a hint is
 * shown in the editor only, until somebody replaces the hint. So is a heading with nothing but hints under it.
 */
final class Hints
{
    private const HINT = '/\{\{[^{}]+\}\}/u';

    public static function in(string $text): bool
    {
        return preg_match(self::HINT, $text) === 1;
    }

    /** The text as readers see it. */
    public static function strip(string $text): string
    {
        return self::in($text) ? implode("\n", array_diff_key($lines = self::lines($text), self::hidden($lines))) : $text;
    }

    /** How many lines wait to be filled in. */
    public static function count(string $text): int
    {
        return self::in($text) ? count(array_filter(self::hidden(self::lines($text)))) : 0;
    }

    /** @return array<int,bool> line number => true for a hint, false for a heading that only has hints under it */
    private static function hidden(array $lines): array
    {
        $hidden = [];
        $headings = [];
        $open = []; // headings whose section has not ended: [line, level, has a hint, has text]
        $close = function (int $level) use (&$open, &$hidden, &$headings): void {
            while ($open && end($open)[1] >= $level) {
                [$line, , $hint, $text] = array_pop($open);
                if ($hint && !$text) {
                    // Every heading after it so far is below it.
                    $hidden += array_fill_keys(array_filter($headings, fn ($h) => $h >= $line), false);
                }
                if ($open) {
                    $open[array_key_last($open)][2] = end($open)[2] || $hint;
                    $open[array_key_last($open)][3] = end($open)[3] || $text;
                }
            }
        };
        $fence = null;
        foreach ($lines as $i => $line) {
            $isHint = false;
            if (preg_match('/^\s{0,3}(`{3,}|~{3,})(.*)$/', $line, $f) && ($fence === null || ($f[1][0] === $fence[0] && strlen($f[1]) >= strlen($fence) && trim($f[2]) === ''))) {
                $fence = $fence === null ? $f[1] : null;
            } elseif ($fence === null && self::in($line)) {
                $hidden[$i] = $isHint = true;
            } elseif ($fence === null && preg_match('/^ {0,3}(#{1,6})(?:\s|$)/', $line, $h)) {
                $close(strlen($h[1]));
                $headings[] = $i;
                $open[] = [$i, strlen($h[1]), false, false];
                continue;
            }
            if ($open && trim($line) !== '') {
                $open[array_key_last($open)][$isHint ? 2 : 3] = true;
            }
        }
        $close(0);
        return $hidden;
    }

    private static function lines(string $text): array
    {
        return preg_split('/\r\n|\r|\n/', $text);
    }
}
