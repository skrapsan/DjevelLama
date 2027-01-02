<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

/**
 * Takes out of Markdown what its readers would not see on the page: where a link leads when they do not know the note, the file
 * names of pictures, and what Markdown itself keeps out of sight.
 */
final class PlainText
{
    private const CODES = '/!\[\[([^\[\]|#\n]+\.(?:jpe?g|png|gif|webp))((?:\|[^\[\]|\n]*)*)\]\]|\[\[([^\[\]|#\n]+)(?:#[^\[\]|\n]*)?(?:\|([^\[\]\n]+))?\]\]/iu';

    /**
     * @param callable(string): ?string $title the title of the note with this name, or null when the readers do not know it
     * @param callable(string): ?string $picture the file name to use for a picture, or null to leave it out
     */
    public static function clean(string $text, callable $title, callable $picture): string
    {
        // Definitions such as [//]: # (a comment) show nothing by themselves. Only the first one with a name that is used counts.
        $seen = [];
        $text = preg_replace_callback('/^[ \t>*+\-]*\[((?:[^\[\]\\\\]|\\\\.)+)\]:[ \t]*(?:\n[ \t>]*)?\S+(?:[ \t]*(?:\n[ \t>]*)?(?:"[^"]*"|\'[^\']*\'|\((?:[^()\\\\]|\\\\.)*\)))?[ \t]*$/mu', function (array $m) use ($text, &$seen): string {
            $name = mb_strtolower($m[1]);
            $used = !isset($seen[$name]) && preg_match('/\[' . preg_quote($m[1], '/') . '\](?!:)/iu', $text);
            $seen[$name] = true;
            return $used ? $m[0] : '';
        }, $text) ?? '';
        // After the name of a language, the first line of a code block shows nothing.
        $text = preg_replace(['/^([ \t>*+\-]*`{3,}[ \t]*[^\s`]*)[ \t][^`\n]*$/mu', '/^([ \t>*+\-]*~{3,}[ \t]*\S*)[ \t].*$/mu'], '$1', $text) ?? '';
        return preg_replace_callback(self::CODES, function (array $m) use ($title, $picture): string {
            if (($m[1] ?? '') !== '') {
                $file = $picture(trim($m[1]));
                return $file === null ? '' : "![[$file{$m[2]}]]";
            }
            $name = trim($m[3]);
            $label = trim($m[4] ?? '') !== '' ? trim($m[4]) : $name;
            $to = $title($name);
            return $to === null ? $label : self::link($to, $label);
        }, $text) ?? '';
    }

    public static function link(string $title, string $label = ''): string
    {
        // A title may hold characters that a link cannot. Then only the text is left.
        return preg_match('/[\[\]|#\n]/', $title) ? ($label ?: $title) : ($label === '' || $label === $title ? "[[$title]]" : "[[$title|$label]]");
    }

    /** A box that Obsidian and other programs know, and that can still be read as a quote in the rest. */
    public static function box(string $kind, string $title, string $text): string
    {
        return "> [!$kind] $title\n>\n" . preg_replace(['/^/m', '/^> $/m'], ['> ', '>'], trim($text, "\n")) . "\n";
    }
}
