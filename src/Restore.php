<?php
declare(strict_types=1);

namespace DjevelLama;

use DjevelLama\Notes\{NoteException, WorldFiles};

/** Puts a backup of the whole site into a new, empty installation. It never overwrites anything. */
final class Restore
{
    private Unzip $zip;
    private array $about;

    public function __construct(string $file, private string $dataDir)
    {
        $this->zip = new Unzip($file, 4 << 30);
        $about = json_decode((string) $this->zip->read(Backup::ABOUT, 1 << 20), true);
        if (!is_array($about) || !is_int($about['format'] ?? null) || !is_string($about['schema'] ?? null) || !is_array($about['rows'] ?? null)) {
            throw new NoteException('This is not a backup of a whole site. An exported world or campaign is imported from the front page, after the installation.');
        }
        if ($about['format'] > Backup::FORMAT || !in_array($about['schema'], Migrator::names(), true)) {
            throw new NoteException('This backup comes from a newer version of DjevelLama. Upload the newest version first.');
        }
        $this->about = $about;
    }

    /** The administrator with this password. It shows that the person may have what is in the backup, and can log in afterwards. */
    public function administrator(string $name, #[\SensitiveParameter] string $password): array
    {
        foreach ($this->rows('users') as $u) {
            if (is_string($u['username'] ?? null) && mb_strtolower($u['username']) === mb_strtolower(trim($name)) && ($u['is_admin'] ?? 0) && ($u['is_active'] ?? 0) && password_verify($password, (string) ($u['password_hash'] ?? ''))) {
                return $u;
            }
        }
        sleep(1);
        throw new NoteException('The backup has no administrator with this username and password. Use the password from when the backup was made.');
    }

    public function run(Db $db, string $siteUrl): void
    {
        if (array_filter(glob("{$this->dataDir}/worlds/*") ?: [], is_dir(...))) {
            throw new NoteException('There are already worlds in data/worlds. Move that folder to another place first, so nothing in it is lost.');
        }
        if ($db->hasTable('users')) {
            throw new NoteException('There is already a DjevelLama in this database. Use an empty database, or another table prefix.');
        }
        $pictures = [];
        try {
            $db->exec('SET FOREIGN_KEY_CHECKS = 0');
            $migrator = new Migrator($db, $this->dataDir);
            // First as it was when the backup was made, and then the changes since.
            $migrator->migrate($this->about['schema']);
            $db->transaction(function () use ($db): void {
                // Tables that came later are not in an older backup.
                foreach (array_intersect(Backup::TABLES, array_keys($this->about['rows'])) as $table) {
                    $this->table($db, $table);
                }
            });
            $migrator->migrate();
            $db->exec('SET FOREIGN_KEY_CHECKS = 1');
            foreach ($this->zip->names() as $name) {
                if (!self::isSafe($name)) {
                    continue;
                }
                $data = $this->zip->read($name, 1 << 30) ?? throw new NoteException("The backup is damaged: $name cannot be read.");
                $file = "{$this->dataDir}/$name";
                if (!str_starts_with($name, 'worlds/')) {
                    $pictures[] = $file;
                }
                WorldFiles::write($file, $data);
                @touch($file, $this->zip->time($name));
            }
            $settings = new Settings($db);
            if ($settings->get('site_url') !== '') {
                $settings->set('site_url', $siteUrl);
            }
            $settings->set('https_hosts', ''); // it may not work where the site is now
            $settings->set('backup_tried', (string) time());
        } catch (\Throwable $e) {
            foreach ([...Backup::TABLES, ...Backup::LEFT_OUT] as $table) {
                $db->exec("DROP TABLE IF EXISTS {{$table}}");
            }
            WorldFiles::removeTree("{$this->dataDir}/worlds");
            array_map(fn ($f) => @unlink($f), $pictures);
            @unlink("{$this->dataDir}/.schema");
            throw $e;
        }
    }

    private function table(Db $db, string $table): void
    {
        $db->run("DELETE FROM {{$table}}");
        $some = [];
        $columns = null;
        $n = 0;
        $save = function () use ($db, $table, &$some, &$columns): void {
            if ($some) {
                $db->insertAll("{{$table}} (`" . implode('`,`', $columns) . '`)', $some);
                $some = [];
            }
        };
        foreach ($this->rows($table) as $row) {
            if (array_keys($row) !== $columns) {
                $save();
                $columns = array_keys($row);
                if (array_any($columns, fn ($c) => !preg_match('/^[a-z_]{1,64}$/D', (string) $c))) {
                    throw new NoteException('The backup is damaged, so its database cannot be read.');
                }
            }
            $some[] = array_values($row);
            $n++;
            if (count($some) === 200) {
                $save();
            }
        }
        $save();
        if ($n !== $this->about['rows'][$table]) {
            throw new NoteException("The backup is damaged: a part of the table $table is missing.");
        }
    }

    /** @return iterable<array<string,mixed>> */
    private function rows(string $table): iterable
    {
        for ($i = 1; in_array("database/$table.$i.jsonl", $this->names ??= $this->zip->names(), true); $i++) {
            $data = $this->zip->read("database/$table.$i.jsonl", 1 << 30) ?? throw new NoteException('The backup is damaged, so its database cannot be read.');
            foreach (explode("\n", rtrim($data, "\n")) as $line) {
                $row = json_decode($line, true);
                yield is_array($row) && $row ? $row : throw new NoteException('The backup is damaged, so its database cannot be read.');
            }
        }
    }

    private ?array $names = null;

    /** Only files below the two folders, and nothing a web server could run. */
    private static function isSafe(string $name): bool
    {
        return preg_match('#^(worlds/[^/]+|pictures|themes/[a-z0-9-]+)/#', $name) && !preg_match('#(^|/)\.{1,2}(/|$)|[\x00-\x1f\\\\]|//#', $name) && !preg_match('/\.(ph\w*|cgi|pl|py|s?html?|asp\w*|jsp|htaccess|ini)(\.|$)/i', basename($name));
    }
}
