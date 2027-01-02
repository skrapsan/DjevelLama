<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

use DjevelLama\Http\HttpError;

/** Reads and writes files in a world's folder. */
final class WorldFiles
{
    public function __construct(private string $dataDir)
    {
    }

    /** @param array $c campaign row including world_slug */
    public function dir(array $c): string
    {
        return $this->dataDir . '/worlds/' . $c['world_slug'];
    }

    /** Whether the database can hold the path. Names from old programs may not be UTF-8. */
    public static function isIndexable(string $path): bool
    {
        return mb_check_encoding($path, 'UTF-8') && mb_strlen($path) <= 500;
    }

    /** Runs $fn while nobody else can change the world. Do not nest calls: that would wait forever. */
    public function locked(array $c, callable $fn): mixed
    {
        self::ensureDir($this->dir($c));
        $lock = @fopen($this->dir($c) . '/.lock', 'c') ?: throw new HttpError(500, 'The server may not write in the folder of this world. Check the permissions of data/worlds.');
        flock($lock, LOCK_EX);
        try {
            return $fn();
        } finally {
            flock($lock, LOCK_UN);
        }
    }

    /**
     * @param list<string> $closed gets the folders that could not be opened
     * @return list<string> matching paths relative to the world folder; dot folders are skipped
     */
    public function find(string $dir, string $pattern, string $sub = '', array &$closed = []): array
    {
        $out = [];
        $names = @scandir("$dir/$sub");
        if ($names === false) {
            $closed[] = $sub;
        }
        foreach ($names ?: [] as $name) {
            if ($name[0] === '.' || is_link("$dir/$sub$name")) {
                continue;
            }
            if (is_dir("$dir/$sub$name")) {
                array_push($out, ...$this->find($dir, $pattern, "$sub$name/", $closed));
            } elseif (preg_match($pattern, $name)) {
                $out[] = "$sub$name";
            }
        }
        return $out;
    }

    /**
     * Moves a file to the trash, in a folder of its own that also remembers where it came from.
     *
     * @param array<string,?int> $children the order of its child notes by id, so they can be put back
     */
    public static function trash(string $dir, string $path, array $children = []): void
    {
        if (is_file("$dir/$path")) {
            $to = "$dir/.trash/" . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4));
            self::write("$to/info.json", json_encode(['path' => $path, 'children' => (object) $children], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
            rename("$dir/$path", "$to/" . basename($path));
        }
    }

    /** Removes a file from the trash with the folder made for it, or a whole folder of files. */
    public static function removeFolder(string $folder, string $file = ''): void
    {
        if ($file !== '' && basename($folder) === '.trash') {
            @unlink($file); // from before files in the trash had folders
            return;
        }
        array_map('unlink', array_filter(glob(addcslashes($folder, '\\*?[') . '/*') ?: [], 'is_file'));
        @rmdir($folder);
    }

    /** Turns a title into a safe file name without an extension. */
    /** Deletes a folder and all that is in it. */
    public static function removeTree(string $dir): void
    {
        foreach (is_dir($dir) ? array_diff(scandir($dir) ?: [], ['.', '..']) : [] as $n) {
            is_dir("$dir/$n") && !is_link("$dir/$n") ? self::removeTree("$dir/$n") : @unlink("$dir/$n");
        }
        @rmdir($dir);
    }

    public static function name(string $title, int $bytes = 200): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x00-\x1f\x7f:*?"<>|\/\\\\#^\[\]]+/u', ' ', $title)) ?? '', ' .');
        return mb_strcut($name === '' ? 'Untitled' : $name, 0, $bytes);
    }

    public static function ensureDir(string $dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new NoteException('The server could not create a folder in data/. Check its write permissions.');
        }
    }

    public static function write(string $file, string $content): void
    {
        self::ensureDir(dirname($file));
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $content) !== strlen($content) || !@rename($tmp, $file)) {
            @unlink($tmp);
            throw new NoteException('The file could not be written to disk. Check free space and write permissions for data/.');
        }
    }
}
