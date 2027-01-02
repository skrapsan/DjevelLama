<?php
declare(strict_types=1);

namespace DjevelLama;

use DjevelLama\Notes\{NoteException, WorldFiles};

/**
 * Backups of the whole site in data/backups, made by hand or on a schedule. They hold everything that members wrote, also what
 * administrators cannot read on the site, so the pages where people write such things must say so. Restore reads them.
 */
final class Backup
{
    public const FORMAT = 1;
    public const ABOUT = 'djevellama-backup.json';
    public const EVERY = [0 => 'Never', 1 => 'Every day', 7 => 'Every week', 30 => 'Every month'];
    public const ID = '\d{8}-\d{6}-[a-f0-9]{8}(?:-auto)?';

    /** All tables but those with what soon expires. A new table must be added here. */
    public const TABLES = ['users', 'identities', 'sign_ups', 'settings', 'worlds', 'world_editors', 'campaigns', 'members', 'offers', 'campaign_libraries', 'invites', 'notes', 'note_names', 'note_links',
        'note_chunks', 'note_images', 'note_dates', 'note_stats', 'images', 'reveals', 'public_reveals', 'journal', 'comments', 'messages', 'message_reads', 'fights', 'todos'];
    public const LEFT_OUT = ['login_failures', 'email_links', 'migrations'];
    private const PICTURE = '/\.(jpe?g|png|gif|webp)$/i';
    private const ROWS = 2000;

    public function __construct(private Db $db, private Settings $settings, private WorldFiles $files, private string $dataDir)
    {
    }

    /** @return list<array{id:string,time:int,size:int,auto:bool}> newest first */
    public function all(): array
    {
        $out = [];
        foreach (glob("{$this->dataDir}/backups/*.zip") ?: [] as $file) {
            $id = basename($file, '.zip');
            if (preg_match('/^' . self::ID . '$/D', $id)) {
                $out[] = ['id' => $id, 'time' => (int) strtotime(substr($id, 0, 8) . 'T' . substr($id, 9, 6) . 'Z'), 'size' => (int) filesize($file), 'auto' => str_ends_with($id, '-auto')];
            }
        }
        return array_reverse($out);
    }

    public function file(string $id): string
    {
        return "{$this->dataDir}/backups/$id.zip";
    }

    public function isDue(): bool
    {
        $days = (int) $this->settings->get('backup_every');
        // After one that failed, tomorrow is soon enough.
        $wait = $this->settings->get('backup_error') === '' ? $days : min(1, $days);
        return $days > 0 && (int) $this->settings->get('backup_tried') <= time() - $wait * 86400 + 600;
    }

    /** Makes the scheduled one, and removes the oldest of those. Ones made by hand stay until someone deletes them. */
    public function runSchedule(): void
    {
        $this->make(true);
        foreach (array_slice(array_filter($this->all(), fn ($b) => $b['auto']), max(1, (int) $this->settings->get('backup_keep'))) as $old) {
            @unlink($this->file($old['id']));
        }
    }

    public function make(bool $auto = false): ?string
    {
        WorldFiles::ensureDir("{$this->dataDir}/backups");
        $lock = fopen("{$this->dataDir}/backups/.lock", 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            return $auto ? null : throw new NoteException('A backup is being made right now. Wait a little and try again.');
        }
        if ($auto) {
            $this->settings->forget();
            if (!$this->isDue()) {
                return null; // somebody else was first
            }
            $this->settings->set('backup_tried', (string) time());
            // Stays if the server stops it halfway.
            $this->settings->set('backup_error', 'The server stopped it before it was finished.');
        }
        foreach (glob("{$this->dataDir}/backups/*.part") ?: [] as $left) {
            @unlink($left);
        }
        $id = gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4)) . ($auto ? '-auto' : '');
        $part = $this->file($id) . '.part';
        try {
            $zip = new Zip($part);
            $this->fill($zip);
            $zip->finish();
            if (!@rename($part, $this->file($id))) {
                throw new NoteException('The server could not save the file.');
            }
        } catch (\Throwable $e) {
            @unlink($part);
            if ($auto) {
                $this->settings->set('backup_error', $e instanceof NoteException ? $e->getMessage() : 'The details are in data/logs/error.log.');
            }
            throw $e;
        }
        if ($auto) {
            $this->settings->set('backup_error', '');
        }
        return $id;
    }

    private function fill(Zip $zip): void
    {
        $worlds = $this->db->all('SELECT id AS world_id, slug AS world_slug FROM {worlds} ORDER BY id');
        $rows = [];
        // Nobody can save a note while the text is read, so the files and the database agree.
        $this->allLocked($worlds, function () use ($zip, &$rows): void {
            $this->db->transaction(function () use ($zip, &$rows): void {
                foreach (self::TABLES as $table) {
                    $rows[$table] = $this->table($zip, $table);
                }
            });
            $this->folder($zip, 'worlds', false);
        });
        $this->folder($zip, 'worlds', true);
        $this->folder($zip, 'pictures', null);
        $this->folder($zip, 'themes', null);
        $zip->add(self::ABOUT, json_encode(['format' => self::FORMAT, 'made' => gmdate('Y-m-d\TH:i:s\Z'), 'schema' => $this->db->value('SELECT MAX(name) FROM {migrations}'), 'rows' => $rows], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
    }

    private function allLocked(array $worlds, callable $fn): void
    {
        $w = array_shift($worlds);
        $w === null ? $fn() : $this->files->locked($w, fn () => $this->allLocked($worlds, $fn));
    }

    /** One JSON object for each row, in files of a size that a small server can read. */
    private function table(Zip $zip, string $table): int
    {
        $n = $part = 0;
        $lines = '';
        $save = function () use ($zip, $table, &$part, &$lines): void {
            if ($lines !== '') {
                $zip->add("database/$table." . ++$part . '.jsonl', $lines);
                $lines = '';
            }
        };
        foreach ($this->db->each("SELECT * FROM {{$table}}") as $row) {
            $lines .= json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
            if (++$n % self::ROWS === 0 || strlen($lines) > 8 << 20) {
                $save();
            }
        }
        $save();
        return $n;
    }

    /** @param ?bool $pictures only those, all but those, or null for everything */
    private function folder(Zip $zip, string $folder, ?bool $pictures): void
    {
        $root = "{$this->dataDir}/$folder";
        if (!is_dir($root)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            if (!$file->isFile() || $file->isLink() || basename($path) === '.lock' || str_ends_with($path, '.tmp') || ($pictures !== null && (preg_match(self::PICTURE, $path) === 1) !== $pictures)) {
                continue;
            }
            $data = @file_get_contents($file->getPathname());
            if ($data !== false) {
                $zip->add("$folder/$path", $data, $file->getMTime());
            } elseif (is_file($file->getPathname())) {
                throw new NoteException("The server could not read data/$folder/$path.");
            }
        }
    }
}
