<?php
declare(strict_types=1);

namespace DjevelLama;

use DjevelLama\Notes\{ImageCleaner, NoteException, WorldFiles};
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/** The themes made for a world: files in its .themes folder, with their pictures. A world or campaign that uses one has "own:<id>" as its theme. */
final class ThemeStore
{
    public const ID = '[a-z0-9][a-z0-9-]{0,31}';
    public const PICTURE = self::ID . '-[0-9a-f]{12}\.(?:jpg|png|webp)';
    private const MAX = 40;
    private const MAX_NAME = 60;
    private array $read = [];

    public function __construct(private WorldFiles $files)
    {
    }

    /** @return array<string,array> id => theme */
    public function all(array $c): array
    {
        $out = [];
        foreach (glob(addcslashes($this->dir($c), '\\*?[') . '/*.yaml') ?: [] as $file) {
            if ($t = $this->get($c, $id = basename($file, '.yaml'))) {
                $out[$id] = $t;
            }
        }
        uasort($out, fn ($a, $b) => strcasecmp($a['name'], $b['name']));
        return $out;
    }

    /** A theme, its hash, and its picture only if that is there. Null if it does not exist or cannot be read. */
    public function get(array $c, string $id): ?array
    {
        $file = $this->dir($c) . "/$id.yaml";
        if (!preg_match('/^' . self::ID . '$/D', $id) || !is_file($file)) {
            return null;
        }
        return $this->read[$file] ??= (function () use ($c, $id, $file): ?array {
            $raw = (string) file_get_contents($file);
            try {
                $data = mb_check_encoding($raw, 'UTF-8') ? Yaml::parse($raw) : null;
            } catch (ParseException) {
                $data = null;
            }
            if (!is_array($data)) {
                return null;
            }
            $name = is_scalar($data['name'] ?? null) ? mb_substr(self::line((string) $data['name']), 0, self::MAX_NAME) : '';
            $picture = is_string($data['picture'] ?? null) && $this->picture($c, $data['picture']) !== null ? $data['picture'] : '';
            return ['name' => $name !== '' ? $name : $id, 'picture' => $picture, 'hash' => sha1($raw)] + ThemeMaker::clean($data, ThemeMaker::from(Themes::PLAIN));
        })();
    }

    /** Where a picture is, or null without one. */
    public function picture(array $c, string $name): ?string
    {
        $file = $this->dir($c) . "/$name";
        return preg_match('/^' . self::PICTURE . '$/D', $name) && is_file($file) ? $file : null;
    }

    /** A picture from a content pack, without what a camera writes in it. @return array{string,string} the picture, and what kind it is */
    public static function cleaned(string $data): array
    {
        $kind = @getimagesizefromstring($data)['mime'] ?? '';
        return in_array($kind, ['image/jpeg', 'image/png', 'image/webp'], true) ? [ImageCleaner::clean($data, $kind), $kind] : throw new NoteException('Its picture cannot be read.');
    }

    /**
     * @param ?string $id null for a new one
     * @param array $t from ThemeMaker::clean
     * @param ?array{string,string} $upload a new picture and what kind it is
     * @return string its id
     */
    public function save(array $c, ?string $id, array $t, string $name, string $baseHash, ?array $upload, bool $remove): string
    {
        $name = self::line($name);
        if ($name === '' || mb_strlen($name) > self::MAX_NAME) {
            throw new NoteException('Give the theme a name of 1 to ' . self::MAX_NAME . ' characters.');
        }
        return $this->files->locked($c, function () use ($c, $id, $t, $name, $baseHash, $upload, $remove): string {
            $this->read = [];
            $all = $this->all($c);
            foreach ($all as $other => $x) {
                if ((string) $other !== $id && mb_strtolower($x['name']) === mb_strtolower($name)) {
                    throw new NoteException("There is already a theme called “{$x['name']}”.");
                }
            }
            $old = $id === null ? null : $this->same($all[$id] ?? null, $baseHash);
            if ($id === null) {
                if (count($all) >= self::MAX) {
                    throw new NoteException('A world can have up to ' . self::MAX . ' themes.');
                }
                $base = trim(substr(preg_replace('/[^a-z0-9]+/', '-', strtr(mb_strtolower($name), ['æ' => 'ae', 'ø' => 'o', 'å' => 'a', 'ö' => 'o', 'ä' => 'a', 'ü' => 'u', 'é' => 'e'])) ?? '', 0, 24), '-') ?: 'theme';
                for ($id = $base, $i = 2; is_file($this->dir($c) . "/$id.yaml") || ctype_digit($id) || in_array($id, ['new', 'preview'], true); $i++) {
                    $id = "$base-t$i";
                }
            }
            $t['picture'] = $remove ? '' : $old['picture'] ?? '';
            if ($upload !== null) {
                $t['picture'] = "$id-" . bin2hex(random_bytes(6)) . '.' . ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$upload[1]];
                WorldFiles::write($this->dir($c) . "/{$t['picture']}", $upload[0]);
            }
            WorldFiles::write($this->dir($c) . "/$id.yaml", Yaml::dump(['name' => $name] + array_diff_key($t, ['hash' => 1]), 3, 2));
            if (($old['picture'] ?? '') !== $t['picture']) {
                $this->drop($c, $old['picture'] ?? '');
            }
            $this->read = [];
            return $id;
        });
    }

    public function delete(array $c, string $id, string $baseHash): void
    {
        $this->files->locked($c, function () use ($c, $id, $baseHash): void {
            $this->read = [];
            $old = $this->same($this->get($c, $id), $baseHash);
            WorldFiles::trash($this->files->dir($c), ".themes/$id.yaml");
            $this->drop($c, $old['picture']);
            $this->read = [];
        });
    }

    private function same(?array $now, string $baseHash): array
    {
        return match (true) {
            $now === null => throw new NoteException('This theme no longer exists.'),
            $now['hash'] !== $baseHash => throw new NoteException('Someone else changed this theme while you were editing. Open it again and make your changes there.'),
            default => $now,
        };
    }

    private function drop(array $c, string $picture): void
    {
        if ($picture !== '') {
            WorldFiles::trash($this->files->dir($c), ".themes/$picture");
        }
    }

    private static function line(string $s): string
    {
        return trim(preg_replace('/[\s\x00-\x1f\x7f]+/u', ' ', $s) ?? '');
    }

    private function dir(array $c): string
    {
        return $this->files->dir($c) . '/.themes';
    }
}
