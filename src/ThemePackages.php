<?php
declare(strict_types=1);

namespace DjevelLama;

use DjevelLama\Notes\{ImageCleaner, NoteException, WorldFiles};
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Themes that administrators have installed from ZIP files, for the whole site. Each has a folder in data/themes with about.yaml,
 * theme.css, and the fonts and pictures that it uses, named by their content. They are chosen as "pack:<id>".
 */
final class ThemePackages
{
    public const MOST = 20 << 20;
    private const MAX = 60;
    private const CSS = 500_000;
    private const FILES = ['woff2' => 'font/woff2', 'woff' => 'font/woff', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'gif' => 'image/gif'];
    private array $read = [];

    public function __construct(private string $dataDir)
    {
    }

    /** @return array<string,array> id => theme */
    public function all(): array
    {
        $out = [];
        foreach (glob(addcslashes($this->dir(), '\\*?[') . '/*/about.yaml') ?: [] as $file) {
            if ($t = $this->get($id = basename(dirname($file)))) {
                $out[$id] = $t;
            }
        }
        uasort($out, fn ($a, $b) => strcasecmp($a['name'], $b['name']));
        return $out;
    }

    /** @return ?array{name:string,about:string,author:string,version:string,light:array,dark:array,warnings:list<string>} */
    public function get(string $id): ?array
    {
        if (!preg_match('/^[a-z0-9-]{1,30}$/D', $id) || !is_file($this->dir() . "/$id/theme.css") || !is_file($file = $this->dir() . "/$id/about.yaml")) {
            return null;
        }
        return $this->read[$id] ??= (function () use ($file, $id): array {
            $about = self::yaml((string) file_get_contents($file));
            $t = ThemeMaker::clean($about, ThemeMaker::from(Themes::PLAIN));
            return ['name' => self::line($about, 'name', 60) ?: $id, 'about' => self::line($about, 'about', 120), 'author' => self::line($about, 'author', 80), 'version' => self::line($about, 'version', 12),
                'light' => $t['light'], 'dark' => $t['dark'], 'warnings' => array_values(array_filter((array) ($about['warnings'] ?? []), is_string(...)))];
        })();
    }

    /** @return ?array{string,string} where the style sheet or another file is, and what kind it is */
    public function file(string $id, string $name): ?array
    {
        if ($this->get($id) === null) {
            return null;
        }
        $file = $name === 'css' ? $this->dir() . "/$id/theme.css" : (glob(addcslashes($this->dir(), '\\*?[') . "/$id/$name.*")[0] ?? null);
        $kind = $name === 'css' ? 'text/css; charset=utf-8' : self::FILES[pathinfo((string) $file, PATHINFO_EXTENSION)] ?? null;
        return $file === null || $kind === null ? null : [$file, $kind];
    }

    /**
     * Installs a package once all of it has been read and found in order.
     *
     * @param string $called the name of the file, for a package that does not say what it is called
     * @return string its id
     */
    public function install(string $zip, string $called, bool $replace): string
    {
        $in = new Unzip($zip, self::MOST);
        // macOS adds files of its own, and many put everything in one folder.
        $names = array_values(array_filter($in->names(), fn ($n) => !preg_match('#^__MACOSX/|(^|/)\.#', $n)));
        $sheets = array_values(array_filter($names, fn ($n) => preg_match('/\.css$/Di', $n)));
        $main = array_values(array_filter($sheets, fn ($n) => strtolower(basename($n)) === 'theme.css')) ?: $sheets;
        usort($main, fn ($a, $b) => substr_count($a, '/') <=> substr_count($b, '/'));
        if (!$main || (count($main) > 1 && strtolower(basename($main[0])) !== 'theme.css')) {
            throw new NoteException('The package needs a style sheet called theme.css.');
        }
        $root = dirname($main[0]) === '.' ? '' : dirname($main[0]) . '/';
        $about = [];
        foreach (['theme.yaml', 'theme.yml', 'theme.json'] as $n) {
            if (in_array($root . $n, $names, true)) {
                $about = self::yaml($in->read($root . $n, 20_000) ?? '') ?: throw new NoteException("$n cannot be read.");
                break;
            }
        }
        $name = self::line($about, 'name', 60) ?: mb_substr(trim(preg_replace('/[\s_\x00-\x1f]+/', ' ', mb_scrub(preg_replace('/\.zip$/i', '', basename($called)))) ?? ''), 0, 60) ?: 'Theme';
        $id = trim(substr(preg_replace('/[^a-z0-9]+/', '-', strtr(mb_strtolower($name), ['æ' => 'ae', 'ø' => 'o', 'å' => 'a', 'ö' => 'o', 'ä' => 'a', 'ü' => 'u', 'é' => 'e'])) ?? '', 0, 30), '-') ?: 'theme-' . substr(sha1($name), 0, 8);
        $old = $this->get($id);
        if ($old !== null && !$replace) {
            throw new NoteException("“{$old['name']}” is already installed. Tick “Replace it” to install this one in its place.");
        }
        $files = $done = [];
        $css = StyleSheet::read($in->read($main[0], self::CSS) ?? throw new NoteException('The style sheet is damaged, or larger than 500 kB.'), function (string $path) use ($in, $root, &$files, &$done): string {
            if (!isset($done[$path])) {
                [$as, $data] = self::usable($path, $in->read($root . $path, self::MOST));
                $files[$as] = $data;
                $done[$path] = pathinfo($as, PATHINFO_FILENAME);
                if (count($files) > self::MAX) {
                    throw new NoteException('The package has more than ' . self::MAX . ' fonts and pictures.');
                }
            }
            return $done[$path]; // lies beside the style sheet
        });
        // Most font licences must follow the font.
        foreach ($names as $n) {
            if (preg_match('/licen[cs]e|ofl|copying|readme/i', basename($n)) && preg_match('/(^[^.]+|\.(txt|md))$/Di', basename($n)) && count($files) < self::MAX * 2) {
                $files['text-' . substr(sha1($n), 0, 8) . '.txt'] = (string) $in->read($n, 100_000);
            }
        }
        $colours = ThemeMaker::seven($css);
        $files['theme.css'] = $css;
        $version = substr(sha1($css . implode(array_keys($files))), 0, 12);
        $files['about.yaml'] = Yaml::dump(['name' => $name, 'about' => self::line($about, 'about', 120), 'author' => self::line($about, 'author', 80), 'version' => $version] + $colours
            + ['warnings' => ThemeMaker::warnings($colours + ThemeMaker::from(Themes::PLAIN))], 3, 2);
        $this->put($id, $files);
        return $id;
    }

    public function remove(string $id): void
    {
        $this->read = [];
        WorldFiles::removeTree($this->dir() . "/$id");
    }

    /** One of the ready-made themes as a package, to begin from. */
    public static function example(string $id): Zip
    {
        $assets = dirname(__DIR__) . '/assets';
        $css = (string) file_get_contents($id === Themes::PLAIN ? "$assets/app.css" : "$assets/themes/$id.css");
        if ($id === Themes::PLAIN) {
            $css = "/* The names a theme can change, with the values they have without one. */\n" . (preg_match('/^:root \{.*?\n\}\n/ms', $css, $m) ? $m[0] : '');
        }
        $zip = new Zip();
        $zip->add('theme.yaml', Yaml::dump(['name' => 'My ' . Themes::ALL[$id][0], 'about' => Themes::ALL[$id][1], 'author' => '']));
        $zip->add('theme.css', $css);
        preg_match_all('#url\((fonts/[\w.-]+)\)#', $css, $m);
        foreach (array_unique($m[1]) as $font) {
            $zip->add($font, (string) file_get_contents("$assets/themes/$font"));
        }
        if ($m[1]) {
            $zip->add('fonts/LICENSE-OFL.txt', (string) file_get_contents("$assets/themes/fonts/LICENSE-OFL.txt"));
        }
        return $zip;
    }

    /** @return array{string,string} what to call a file, and what is in it */
    private static function usable(string $path, ?string $data): array
    {
        $shown = mb_substr(mb_scrub($path), 0, 80);
        $end = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $kind = self::FILES[$end] ?? throw new NoteException("The style sheet uses “{$shown}”. Fonts must be WOFF2 or WOFF, and pictures JPEG, PNG, WebP or GIF.");
        if ($data === null) {
            throw new NoteException("The style sheet uses “{$shown}”, which is not in the package or is damaged.");
        }
        if (str_starts_with($kind, 'font/') ? !str_starts_with($data, $end === 'woff2' ? 'wOF2' : 'wOFF') : (@getimagesizefromstring($data)['mime'] ?? '') !== $kind) {
            throw new NoteException("“{$shown}” is not what its name says.");
        }
        $data = str_starts_with($kind, 'image/') ? ImageCleaner::clean($data, $kind) : $data;
        return [substr(sha1($data), 0, 16) . ".$end", $data];
    }

    /** Writes a new folder and puts it in the place of the old one. */
    private function put(string $id, array $files): void
    {
        $this->read = [];
        $to = $this->dir() . "/$id";
        $new = $this->dir() . '/.' . bin2hex(random_bytes(6));
        try {
            foreach ($files as $name => $data) {
                WorldFiles::write("$new/$name", $data);
            }
            if (is_dir($to) && !@rename($to, "$new.old")) {
                throw new NoteException('The server could not replace the old theme. Check the permissions of data/themes.');
            }
            if (!@rename($new, $to)) {
                @rename("$new.old", $to);
                throw new NoteException('The server could not install the theme. Check the permissions of data/themes.');
            }
        } finally {
            WorldFiles::removeTree($new);
            WorldFiles::removeTree("$new.old");
        }
    }

    private static function yaml(string $raw): array
    {
        try {
            $data = mb_check_encoding($raw, 'UTF-8') ? Yaml::parse($raw) : null;
        } catch (ParseException) {
            $data = null;
        }
        return is_array($data) ? $data : [];
    }

    private static function line(array $in, string $key, int $most): string
    {
        $v = $in[$key] ?? '';
        return is_scalar($v) ? mb_substr(trim(preg_replace('/[\s\x00-\x1f\x7f]+/u', ' ', (string) $v) ?? ''), 0, $most) : '';
    }

    private function dir(): string
    {
        return $this->dataDir . '/themes';
    }
}
