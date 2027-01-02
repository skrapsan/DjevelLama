<?php
declare(strict_types=1);

namespace DjevelLama;

use DjevelLama\Notes\NoteException;

/**
 * Checks a style sheet that someone else has written. CSS can ask another site for a picture when a page has a certain link or
 * text, and so tell that site what people read. Only files in the package can therefore be used, and what cannot be understood
 * with certainty is refused.
 */
final class StyleSheet
{
    private const RULES = ['media', 'supports', 'font-face', 'keyframes', '-webkit-keyframes', 'layer', 'container', 'page', 'property', 'starting-style', 'counter-style', 'scope', 'font-feature-values', 'font-palette-values'];
    /** These take an address as plain text. */
    private const REFUSED = ['src', 'image', 'image-set', '-webkit-image-set'];
    private const INLINE = '#^data:image/(png|jpeg|gif|webp|svg\+xml)[;,]#i';
    private const PAIRS = [')' => '(', ']' => '[', '}' => '{'];

    /** @param callable(string):string $file gives a file in the package its new address, or throws */
    public static function read(string $css, callable $file): string
    {
        $css = preg_replace('/^\xEF\xBB\xBF/', '', $css);
        $css = preg_replace('/^@charset\s+"[\w-]+";/i', '', $css);
        if (!mb_check_encoding($css, 'UTF-8') || preg_match('/[\x00-\x08\x0e-\x1f\x7f]/', $css)) {
            throw new NoteException('The style sheet is not plain text in UTF-8.');
        }
        $out = '';
        $open = [];
        for ($at = 0, $end = strlen($css); $at < $end; $at += strlen($m[0])) {
            $line = fn () => 'line ' . (substr_count($css, "\n", 0, $at) + 1);
            if (preg_match('#\G/\*.*?\*/#s', $css, $m, 0, $at)) {
                $out .= str_repeat("\n", substr_count($m[0], "\n")) . '/**/';
                continue;
            }
            if (preg_match('/\G(?:"(?:[^"\\\\\r\n\f]|\\\\.)*+"|\'(?:[^\'\\\\\r\n\f]|\\\\.)*+\')/s', $css, $m, 0, $at)) {
                $out .= $m[0];
                continue;
            }
            if (preg_match('/\G@?[\w\x80-\xff-]+\(?/', $css, $m, 0, $at)) {
                $word = strtolower($m[0]);
                if ($word === 'url(') {
                    if (!preg_match('/\Gurl\(\s*(?|"([^"\\\\\r\n\f]*)"|\'([^\'\\\\\r\n\f]*)\'|([^\s"\'()\\\\]*))\s*\)/i', $css, $m, 0, $at)) {
                        throw new NoteException("The address in url() on {$line()} of the style sheet cannot be read.");
                    }
                    $out .= 'url("' . str_replace('"', '%22', self::address($m[1], $file, $line)) . '")';
                    continue;
                }
                if ($word[0] === '@' && !in_array(rtrim(substr($word, 1), '('), self::RULES, true)) {
                    throw new NoteException("{$m[0]} on {$line()} of the style sheet is not allowed." . ($word === '@import' ? ' Put everything in one style sheet.' : ''));
                }
                if (str_ends_with($word, '(')) {
                    if (in_array(substr($word, 0, -1), self::REFUSED, true)) {
                        throw new NoteException("{$m[0]}) on {$line()} of the style sheet is not allowed. Use url() with a file in the package.");
                    }
                    $open[] = '(';
                }
                $out .= $m[0];
                continue;
            }
            $m = [$css[$at]];
            if (in_array($m[0], self::PAIRS, true)) {
                $open[] = $m[0];
            } elseif (isset(self::PAIRS[$m[0]]) && array_pop($open) !== self::PAIRS[$m[0]]) {
                throw new NoteException("There is a {$m[0]} too many on {$line()} of the style sheet.");
            } elseif (in_array($m[0], ['\\', '"', "'", '@'], true) || substr($css, $at, 4) === '<!--' || substr($css, $at, 2) === '/*' || ($m[0] === '>' && str_ends_with($out, '--'))) {
                throw new NoteException("The style sheet cannot be read from {$line()}. Backslashes can only be used in quotes.");
            }
            $out .= $m[0];
        }
        return $open ? throw new NoteException('The style sheet does not end as it should. A } is missing.') : $out;
    }

    private static function address(string $to, callable $file, callable $line): string
    {
        if (preg_match(self::INLINE, $to) || preg_match('/^#[\w-]+$/D', $to)) {
            return $to;
        }
        $path = rawurldecode(preg_replace('#^(\./)+|[?\#].*$#s', '', $to));
        if ($path === '' || preg_match('#^[a-z][a-z0-9+.-]*:|^[/\\\\]#i', $path)) {
            throw new NoteException('The style sheet loads “' . mb_substr($to, 0, 80) . "” on {$line()}. Everything it uses must be in the package, so that a theme cannot tell another site what people read.");
        }
        return $file($path);
    }
}
