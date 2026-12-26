<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

/**
 * Splits a note body into public text and secret blocks:
 *
 *   :::secret Title {#k3f9ab}
 *   hidden text
 *   :::
 *
 * When the markup is ambiguous this always hides more, never less: an unclosed
 * block runs to the end of the note, and a ::: inside a code fence does not close it.
 */
final class Secrets
{
    /** Path segment for a block without a usable key. It can never be revealed. */
    public const UNKEYED = '!';

    private const OPEN = '/^[\s>*+\-]*:{3,}\s*secret\b(.*)$/iu';
    private const CLOSE = '/^[\s>]*:{3,}\s*$/u';
    private const KEY = '/\{#([a-z0-9]{4,12})\}\s*$/';

    /** @return list<array{text:string}|array{key:string,path:string,title:string,children:array}> */
    public static function parse(string $body): array
    {
        $lines = self::lines($body);
        $i = 0;
        $seen = [];
        return self::block($lines, $i, '', $seen);
    }

    private static function block(array $lines, int &$i, string $path, array &$seen): array
    {
        $out = [];
        $text = [];
        $fence = null;
        $flush = function () use (&$out, &$text): void {
            if (trim(implode("\n", $text)) !== '') {
                $out[] = ['text' => implode("\n", $text)];
            }
            $text = [];
        };
        for ($n = count($lines); $i < $n; $i++) {
            $line = $lines[$i];
            if (preg_match(self::OPEN, $line, $m)) {
                $flush();
                $key = preg_match(self::KEY, $m[1], $k) && !isset($seen[$k[1]]) ? $k[1] : self::UNKEYED;
                $seen[$key] = true;
                $childPath = $path === '' ? $key : "$path/$key";
                $i++;
                $children = self::block($lines, $i, $childPath, $seen);
                $title = trim(preg_replace('/\{#[^}]*\}\s*$/', '', $m[1]));
                $out[] = ['key' => $key, 'path' => $childPath, 'title' => $title, 'children' => $children];
                $fence = null;
                continue;
            }
            if ($path !== '') {
                if ($fence === null && preg_match('/^\s{0,3}(`{3,}|~{3,})/', $line, $f)) {
                    $fence = $f[1];
                } elseif ($fence !== null && preg_match('/^\s{0,3}(`{3,}|~{3,})\s*$/', $line, $f)
                    && $f[1][0] === $fence[0] && strlen($f[1]) >= strlen($fence)) {
                    $fence = null;
                } elseif ($fence === null && preg_match(self::CLOSE, $line)) {
                    $flush();
                    return $out;
                }
            }
            $text[] = $line;
        }
        $flush();
        return $out;
    }

    /** Gives every secret block a unique key, so reveals survive later edits. */
    public static function ensureKeys(string $body): string
    {
        $seen = [];
        $lines = self::lines($body);
        foreach ($lines as &$line) {
            if (!preg_match(self::OPEN, $line, $m)) {
                continue;
            }
            if (preg_match(self::KEY, $m[1], $k) && !isset($seen[$k[1]])) {
                $seen[$k[1]] = true;
                continue;
            }
            $key = bin2hex(random_bytes(3));
            $seen[$key] = true;
            $line = rtrim(preg_replace('/\s*\{#[^}]*\}\s*$/', '', $line)) . ' {#' . $key . '}';
        }
        return implode("\n", $lines);
    }

    /** Visits every node, depth first: $fn(node, path). */
    public static function walk(array $nodes, callable $fn, string $path = ''): void
    {
        foreach ($nodes as $node) {
            $fn($node, $node['path'] ?? $path);
            if (isset($node['children'])) {
                self::walk($node['children'], $fn, $node['path']);
            }
        }
    }

    private static function lines(string $body): array
    {
        return preg_split('/\r\n|\r|\n/', $body);
    }
}
