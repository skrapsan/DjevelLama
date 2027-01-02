<?php
declare(strict_types=1);

namespace DjevelLama;

/** Applies migrations/NNN_name.sql in order. Runs by itself after new files are uploaded. */
final class Migrator
{
    public function __construct(private Db $db, private string $dataDir)
    {
    }

    public function migrateIfNeeded(): void
    {
        $files = self::files();
        $marker = $this->dataDir . '/.schema';
        if (is_file($marker) && trim((string) file_get_contents($marker)) === basename(end($files))) {
            return;
        }
        $this->migrate();
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_map(basename(...), self::files());
    }

    /** @param ?string $last the last one to apply, for a backup from an earlier version */
    public function migrate(?string $last = null): void
    {
        $files = self::files();
        $marker = $this->dataDir . '/.schema';
        $lock = fopen($this->dataDir . '/.migrate.lock', 'c');
        flock($lock, LOCK_EX);
        $this->db->exec('CREATE TABLE IF NOT EXISTS {migrations} (name VARCHAR(100) PRIMARY KEY, applied_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $done = array_column($this->db->all('SELECT name FROM {migrations}'), 'name');
        foreach ($files as $file) {
            if ($last !== null && basename($file) > $last) {
                break;
            }
            if (in_array(basename($file), $done, true)) {
                continue;
            }
            foreach (preg_split('/;\s*\n/', (string) file_get_contents($file)) as $statement) {
                if (trim($statement) !== '') {
                    $this->db->exec($statement);
                }
            }
            $this->db->run('INSERT INTO {migrations} VALUES (?, UTC_TIMESTAMP())', [basename($file)]);
        }
        if ($last === null) {
            file_put_contents($marker, basename(end($files)));
        }
        flock($lock, LOCK_UN);
    }

    private static function files(): array
    {
        $files = glob(dirname(__DIR__) . '/migrations/*.sql');
        sort($files);
        return $files;
    }
}
