<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

/**
 * The pins on a map, kept as `pins` in the properties at the top of its file. Each has a place in
 * percent of the picture, and the title of a note, a label, or both.
 *
 * A pin with a note is only for people who can see that note. A pin with just a label is for
 * everyone who can see the map. A pin marked `hidden` must also be revealed by itself, in the same
 * way as a secret in the text, with its id as the key.
 */
final class Pins
{
    /** @return array<string,array{x:float,y:float,note:string,label:string,hidden:bool}> by id; anything malformed is left out */
    public static function read(array $meta): array
    {
        $out = [];
        foreach (is_array($meta['pins'] ?? null) ? $meta['pins'] : [] as $i => $p) {
            if (!is_array($p) || !is_numeric($p['x'] ?? null) || !is_numeric($p['y'] ?? null)) {
                continue;
            }
            $pin = self::clean($p['x'], $p['y'], self::text($p['note'] ?? ''), self::text($p['label'] ?? ''),
                array_key_exists('hidden', $p) && $p['hidden'] !== false); // anything unclear counts as hidden
            if (isset($p['note']) && $pin['note'] === '') {
                continue; // it was meant to follow a note, so do not show it to everyone
            }
            $id = $p['id'] ?? '';
            if (!is_string($id) || !preg_match('/^p[0-9a-f]{6}$/D', $id) || isset($out[$id])) {
                $id = 'p' . substr(sha1($i . json_encode($pin)), 0, 6); // written by hand: the same until something changes
            }
            $out[$id] = $pin;
        }
        return $out;
    }

    /** @param array<string,array> $pins @return list<array> for the file */
    public static function write(array $pins): array
    {
        return array_map(fn ($id, $p) => ['id' => $id] + array_filter($p, fn ($v) => $v !== '' && $v !== false), array_keys($pins), $pins);
    }

    /** @return array{x:float,y:float,note:string,label:string,hidden:bool} */
    public static function clean(mixed $x, mixed $y, string $note, string $label, bool $hidden = false): array
    {
        $place = fn (mixed $v): float => is_finite((float) $v) ? round(max(0.0, min(100.0, (float) $v)), 2) : 0.0;
        return ['x' => $place($x), 'y' => $place($y), 'note' => self::text($note), 'label' => self::text($label), 'hidden' => $hidden];
    }

    public static function newId(): string
    {
        return 'p' . bin2hex(random_bytes(3));
    }

    private static function text(mixed $v): string
    {
        return is_scalar($v) ? mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $v) ?? ''), 0, 150) : '';
    }
}
