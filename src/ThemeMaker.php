<?php
declare(strict_types=1);

namespace DjevelLama;

/**
 * Makes a whole theme from the few colours someone has chosen. Text on buttons and in the sidebar, and the colours that mark
 * what is hidden and revealed, are worked out here so that they can always be read. Only the chosen colours can be hard to read.
 */
final class ThemeMaker
{
    /** The colours to choose, by the names they have in app.css. */
    public const COLOURS = ['page' => 'Background', 'ink' => 'Text', 'heading' => 'Headings', 'link' => 'Links', 'rail' => 'Sidebar', 'accent' => 'Buttons', 'mark' => 'Highlights'];
    public const MODES = ['both' => 'Light and dark, as each device is set', 'light' => 'Always light', 'dark' => 'Always dark'];
    public const SIZES = ['normal' => 'Normal', 'larger' => 'Larger'];
    public const SHOWN = ['cover' => 'Once, filling the page', 'pattern' => 'Repeated as a pattern'];
    /** How much of the picture comes through the background colour, in percent. */
    public const CLEAR = ['10' => 'Faint', '20' => 'Soft', '35' => 'Clear', '60' => 'Strong'];
    /** id => [name, what it is called in CSS] */
    public const FONTS = [
        'alegreya' => ['Alegreya, bookish', 'Alegreya, Georgia, serif'],
        'alegreya-sans' => ['Alegreya Sans, friendly and plain', '"Alegreya Sans", "Gill Sans", Calibri, sans-serif'],
        'fraunces' => ['Fraunces, soft and old-fashioned', 'Fraunces, Georgia, serif'],
        'fell' => ['IM Fell English, old print', '"IM Fell English", "EB Garamond", Georgia, serif'],
        'garamond' => ['EB Garamond, classic book', '"EB Garamond", Georgia, serif'],
        'oxanium' => ['Oxanium, technical', 'Oxanium, Barlow, system-ui, sans-serif'],
        'barlow' => ['Barlow, plain and modern', 'Barlow, system-ui, sans-serif'],
        'atkinson' => ['Atkinson Hyperlegible, easy to read', '"Atkinson Hyperlegible Next", Verdana, sans-serif'],
    ];
    public const LEAST = 4.5;
    /** The colours that mark who can see something, light and dark. They keep their hue in every theme. */
    private const MARKS = ['hidden' => ['#93214b', '#f08aac'], 'revealed' => ['#0c665b', '#6fd0bf'], 'some' => ['#8a4b08', '#f0b56a'], 'everyone' => ['#2b4a9b', '#9db6ff']];
    private const PATTERNS = ['hidden' => 'hidden-hatch', 'revealed' => 'party-stripe', 'some' => 'some-dot', 'everyone' => 'everyone-grid'];

    /** A theme to begin with, from a ready-made one. */
    public static function from(string $id): array
    {
        $fonts = ['old-school-blue' => ['fraunces', 'alegreya', 'alegreya-sans'], 'old-manuscript' => ['fell', 'garamond', 'garamond'], 'starship' => ['oxanium', 'barlow', 'barlow'], 'high-contrast' => ['atkinson', 'atkinson', 'atkinson']][$id] ?? ['alegreya', 'alegreya', 'alegreya-sans'];
        $names = ($id !== Themes::PLAIN && Themes::valid($id) ? self::names("themes/$id.css") : []) + self::names('app.css');
        $t = ['name' => '', 'mode' => 'both', 'size' => $id === 'high-contrast' ? 'larger' : 'normal', 'headings' => $fonts[0], 'notes' => $fonts[1], 'rest' => $fonts[2], 'picture' => '', 'shown' => 'cover', 'clear' => '20'];
        foreach (array_keys(self::COLOURS) as $k) {
            for ($v = $names[$k]; preg_match('/^var\(--([a-z-]+)\)$/', $v, $m);) {
                $v = $names[$m[1]];
            }
            [$t['light'][$k], $t['dark'][$k]] = preg_match('/^light-dark\((#\w{6}), (#\w{6})\)$/', $v, $m) ? [$m[1], $m[2]] : [$v, $v];
        }
        return $t;
    }

    /** What was sent or is in a file, with the values of another theme for what is missing or wrong. Nothing else can get into the style sheet. */
    public static function clean(array $in, array $base): array
    {
        $t = $base;
        foreach (['mode' => self::MODES, 'size' => self::SIZES, 'headings' => self::FONTS, 'notes' => self::FONTS, 'rest' => self::FONTS, 'shown' => self::SHOWN, 'clear' => self::CLEAR] as $k => $of) {
            $v = is_int($in[$k] ?? null) ? (string) $in[$k] : $in[$k] ?? null;
            $t[$k] = is_string($v) && isset($of[$v]) ? $v : $t[$k];
        }
        foreach (['light', 'dark'] as $mode) {
            foreach (array_keys(self::COLOURS) as $k) {
                $v = is_array($in[$mode] ?? null) ? $in[$mode][$k] ?? null : null;
                $t[$mode][$k] = is_string($v) && preg_match('/^#[0-9a-f]{6}$/Di', $v) ? strtolower($v) : $t[$mode][$k];
            }
        }
        return $t;
    }

    /** Every name a theme gives a value, except what needs a selector. @param string $picture its address, or nothing */
    public static function values(array $t, string $picture): array
    {
        $clear = $picture === '' ? 0.0 : (int) $t['clear'] / 100;
        [$light, $dark] = [self::colours($t['light'], $clear), self::colours($t['dark'], $clear)];
        $out = [];
        foreach ($light as $k => $v) {
            $out[$k] = $v === $dark[$k] ? $v : "light-dark($v, {$dark[$k]})";
        }
        $veil = sprintf('%02x', (int) round(255 * (1 - (int) $t['clear'] / 100)));
        $veil = "light-dark({$t['light']['page']}$veil, {$t['dark']['page']}$veil)";
        $out['page-image'] = $picture === '' ? 'none' : "linear-gradient($veil, $veil), url(\"$picture\") " . ($t['shown'] === 'cover' ? 'center / cover no-repeat fixed' : 'top left / 24rem repeat');
        return $out + ['serif' => self::FONTS[$t['headings']][1], 'prose' => self::FONTS[$t['notes']][1], 'sans' => self::FONTS[$t['rest']][1]];
    }

    public static function css(array $t, string $picture): string
    {
        $css = '@import url("' . asset('themes/fonts.css') . "\");\n:root {\n";
        foreach (self::values($t, $picture) as $k => $v) {
            $css .= "  --$k: $v;\n";
        }
        $css .= "}\n" . ($t['mode'] === 'both' ? '' : "@media screen { :root { color-scheme: {$t['mode']}; } }\n"); // paper is always light
        return $css . ($t['size'] === 'larger' ? "html { font-size: 112.5%; }\n" : '') . ($t['rest'] === 'garamond' ? "body { font-size: 1.2rem; }\n" : '');
    }

    /** @return list<string> what is hard to read */
    public static function warnings(array $t): array
    {
        $out = [];
        foreach ($t['mode'] === 'both' ? ['light', 'dark'] : [$t['mode']] as $mode) {
            $c = $t[$mode];
            $grounds = self::grounds($c['page'], $t['picture'] === '' ? 0.0 : (int) $t['clear'] / 100);
            foreach (['ink' => 'text is', 'heading' => 'headings are', 'link' => 'links are'] as $k => $what) {
                $flat = self::least($c[$k], array_slice($grounds, 0, 2));
                $least = self::least($c[$k], $grounds);
                if ($least < self::LEAST) {
                    $out[] = ucfirst($mode) . ": $what hard to read" . ($flat >= self::LEAST ? ' where the picture is at its ' . (self::light($c[$k]) < self::light($c['page']) ? 'darkest' : 'lightest') . '. Make the picture fainter, or the colour stronger.'
                        : ' on the background. The contrast is ' . number_format(floor($flat * 10) / 10, 1) . ', and should be at least ' . self::LEAST . '.');
                }
            }
        }
        return $out;
    }

    /** All colours for light or dark, from the chosen ones. @param array<string,string> $c @param float $clear how much of a picture comes through */
    public static function colours(array $c, float $clear = 0.0): array
    {
        $raised = self::raised($c['page']);
        $grounds = self::grounds($c['page'], $clear);
        $is_dark = self::light($c['page']) < 0.18;
        $ground = function (string $colour, float $amount, string ...$texts) use ($c): string {
            for (; $amount > 0.01; $amount /= 2) {
                $g = self::mix($c['page'], $colour, $amount);
                if (array_all([$c['ink'], ...$texts], fn ($t) => self::contrast($t, $g) >= self::LEAST)) {
                    return $g;
                }
            }
            return $c['page'];
        };
        $onRail = self::on($c['rail']);
        $pale = self::mix($onRail, $c['rail'], 0.15);
        $onAccent = self::on($c['accent']);
        $field = $onRail === '#ffffff' && self::contrast('#ffffff', self::mix($c['rail'], '#ffffff', 0.12)) >= self::LEAST ? '#ffffff1f' : ($onRail === '#ffffff' ? '#00000030' : '#ffffff66');
        $out = $c + [
            'raised' => $raised,
            'quiet' => self::readable(self::mix($c['ink'], $c['page'], 0.3), $grounds, $c['ink']),
            'line' => self::mix($c['page'], $c['ink'], 0.2),
            'hover' => $ground($c['ink'], 0.12),
            'quote' => $ground($c['accent'], 0.12, $c['link']),
            'quote-line' => $c['accent'],
            'card-line' => self::mix($c['page'], $c['accent'], 0.6),
            'focus' => array_find([$c['mark'], $c['accent']], fn ($x) => self::contrast($x, $c['page']) >= 3) ?? $c['ink'],
            'on-mark' => self::on($c['mark']),
            'rail-ink' => $onRail,
            'on-rail' => self::contrast($pale, $c['rail']) >= self::LEAST ? $pale : $onRail,
            'rail-mark' => self::contrast($c['mark'], $c['rail']) >= self::LEAST ? $c['mark'] : $onRail,
            'rail-field' => $field,
            'rail-line' => $onRail . '66',
            'on-accent' => $onAccent,
            'accent-hover' => self::mix($c['accent'], $onAccent === '#ffffff' ? '#000000' : '#ffffff', 0.18),
            'campaign' => $c['accent'],
            'on-campaign' => $onAccent,
            'campaign-ground' => $ground($c['accent'], 0.15),
            'campaign-line' => $c['accent'],
        ];
        foreach (self::MARKS as $k => $pair) {
            $out[$k] = self::readable($pair[(int) $is_dark], $grounds);
            $out["$k-ground"] = $ground($out[$k], 0.1, $out[$k]);
            $out[self::PATTERNS[$k]] = self::mix($out["$k-ground"], $out[$k], 0.15);
        }
        return $out;
    }

    /** What text can lie on: the page, boxes, and the darkest and the lightest place a picture can have. @return list<string> */
    private static function grounds(string $page, float $clear): array
    {
        return [$page, self::raised($page), ...$clear > 0 ? [self::mix($page, '#000000', $clear), self::mix($page, '#ffffff', $clear)] : []];
    }

    /** For what lies on the page, such as boxes and forms. */
    private static function raised(string $page): string
    {
        return self::mix($page, '#ffffff', self::light($page) < 0.18 ? 0.06 : 0.6);
    }

    /** White or dark text, whichever can be read on a colour. One of them always can. */
    private static function on(string $ground): string
    {
        return array_find(['#ffffff', '#1d2338'], fn ($t) => self::contrast($t, $ground) >= self::LEAST) ?? '#000000';
    }

    /** Makes a colour darker or lighter until it can be read. */
    private static function readable(string $colour, array $grounds, ?string $towards = null): string
    {
        $towards ??= self::light($grounds[0]) < 0.18 ? '#ffffff' : '#000000';
        for ($i = 0; $i <= 10; $i++) {
            $try = self::mix($colour, $towards, $i / 10);
            if (self::least($try, $grounds) >= self::LEAST) {
                break;
            }
        }
        return $try;
    }

    private static function least(string $text, array $grounds): float
    {
        return min(array_map(fn ($g) => self::contrast($text, $g), $grounds));
    }

    /** How easy one colour is to tell from another, from 1 to 21, as WCAG measures it. */
    public static function contrast(string $a, string $b): float
    {
        [$x, $y] = [self::light($a), self::light($b)];
        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    private static function light(string $hex): float
    {
        [$r, $g, $b] = array_map(fn ($x) => ($x /= 255) <= 0.04045 ? $x / 12.92 : (($x + 0.055) / 1.055) ** 2.4, self::rgb($hex));
        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    private static function mix(string $a, string $b, float $amount): string
    {
        return '#' . implode('', array_map(fn ($x, $y) => sprintf('%02x', (int) round($x + ($y - $x) * $amount)), self::rgb($a), self::rgb($b)));
    }

    /** @return list<int> */
    private static function rgb(string $hex): array
    {
        return array_map(hexdec(...), str_split(substr($hex, 1, 6), 2));
    }

    /** The seven colours of another style sheet, as far as it gives them as plain colours. @return array{light:array,dark:array} */
    public static function seven(string $css): array
    {
        $plain = self::from(Themes::PLAIN);
        $names = preg_match('/:root\s*\{([^{}]*)\}/', $css, $m) && preg_match_all('/--([a-z-]+)\s*:\s*([^;]+)/', $m[1], $v) ? array_combine($v[1], array_map(trim(...), $v[2])) : [];
        $hex = '(#(?:[0-9a-f]{3}){1,2})';
        $long = fn (string $c) => strtolower(strlen($c) === 4 ? "#$c[1]$c[1]$c[2]$c[2]$c[3]$c[3]" : $c);
        foreach (array_keys(self::COLOURS) as $k) {
            $v = $names[$k] ?? '';
            for ($i = 0; $i < 9 && preg_match('/^var\(\s*--([a-z-]+)\s*\)$/', $v, $m); $i++) {
                $v = $names[$m[1]] ?? '';
            }
            if (preg_match("/^(?:light-dark\(\s*$hex\s*,\s*$hex\s*\)|$hex)$/Di", $v, $m)) {
                [$plain['light'][$k], $plain['dark'][$k]] = [$long($m[1] ?: $m[3]), $long($m[2] ?: $m[3])];
            } elseif ($k === 'heading') { // follows the text in app.css
                [$plain['light'][$k], $plain['dark'][$k]] = [$plain['light']['ink'], $plain['dark']['ink']];
            }
        }
        return ['light' => $plain['light'], 'dark' => $plain['dark']];
    }

    /** @return array<string,string> the names at the top of a style sheet */
    private static function names(string $file): array
    {
        $css = (string) file_get_contents(dirname(__DIR__) . "/assets/$file");
        return preg_match('/:root \{(.*?)\n\}/s', $css, $m) && preg_match_all('/^\s*--([a-z-]+): ([^;]+);/m', $m[1], $v) ? array_combine($v[1], $v[2]) : [];
    }
}
