<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

use DjevelLama\Db;

/** The journals of the people in a campaign: a Markdown file for each entry, and an index of them in the database. */
final class Journal
{
    public const READERS = ['me' => 'Only me', 'gm' => 'Me and the game masters', 'party' => 'Everyone in the campaign'];

    public function __construct(private Db $db, private WorldFiles $files)
    {
    }

    /**
     * What the user may read. Entries for their writer alone are never given to game masters, also not when they look as that player.
     *
     * @return list<array> newest first
     */
    public function readable(array $c, int $userId, string $more = '', array $values = []): array
    {
        [$where, $p] = match (true) {
            $c['view_as'] !== null => ["(j.readers = 'party' OR (j.readers = 'gm' AND j.user_id = ?))", $c['view_as_id']],
            $c['is_gm'] => ["(j.readers IN ('gm', 'party') OR j.user_id = ?)", $userId],
            default => ["(j.readers = 'party' OR j.user_id = ?)", $userId],
        };
        return $this->db->all("SELECT j.*, u.username, u.picture FROM {journal} j JOIN {users} u ON u.id = j.user_id WHERE j.campaign_id = ? AND $where $more ORDER BY j.created_at DESC, j.uid", [$c['id'], $p, ...$values]);
    }

    public function find(array $c, int $userId, string $uid): ?array
    {
        return $this->readable($c, $userId, 'AND j.uid = ?', [$uid])[0] ?? null;
    }

    /** @return list<array> */
    public function search(array $c, int $userId, string $query): array
    {
        $words = array_slice(preg_split('/\s+/u', trim($query), -1, PREG_SPLIT_NO_EMPTY), 0, 8);
        return $words ? $this->readable($c, $userId, str_repeat("AND CONCAT(j.title, '\n', j.body) LIKE ? ", count($words)), array_map(fn ($w) => '%' . addcslashes($w, '\\%_') . '%', $words)) : [];
    }

    /** @return array{string,string} the text and the hash of the file */
    public function read(array $c, array $entry): array
    {
        $raw = @file_get_contents($this->file($c, $entry['uid']));
        return $raw === false ? throw new NoteException('The file of this entry is missing from the server.') : [Document::parse($raw)->body, sha1($raw)];
    }

    /** @param ?array $entry one the user wrote, or null for a new one */
    public function save(array $c, int $userId, string $username, ?array $entry, string $title, string $body, string $readers, string $hash = ''): string
    {
        $title = trim(preg_replace('/\s+/u', ' ', $title) ?? '');
        if ($title === '' || mb_strlen($title) > 150) {
            throw new NoteException('Give the entry a title of 1 to 150 characters.');
        }
        if (!isset(self::READERS[$readers])) {
            throw new NoteException('Choose who can read the entry.');
        }
        $body = str_replace("\r\n", "\n", $body);
        if (!mb_check_encoding($body, 'UTF-8') || strlen($body) > 500000) {
            throw new NoteException('The text is too long. Divide it into several entries.');
        }
        return $this->files->locked($c, function () use ($c, $userId, $username, $entry, $title, $body, $readers, $hash): string {
            if ($entry !== null && !hash_equals($this->read($c, $entry)[1], $hash)) {
                throw new NoteException('You changed this entry somewhere else in the meantime. Your text is still below. Copy it, open the entry again and merge the two.');
            }
            $uid = $entry['uid'] ?? $this->newUid();
            $now = gmdate('Y-m-d H:i:s');
            $written = $entry['created_at'] ?? $now;
            WorldFiles::write($this->file($c, $uid), (new Document(['id' => $uid, 'title' => $title, 'author' => $username, 'readers' => $readers, 'written' => $written], $body))->toString());
            $order = array_keys(self::READERS);
            $wider = $entry === null || array_search($readers, $order, true) > array_search($entry['readers'], $order, true);
            $this->index($uid, (int) $c['id'], $userId, $readers, $title, $body, $written, $wider ? $now : $entry['shared_at']);
            return $uid;
        });
    }

    /** For good. The trash is open to game masters, so an entry never goes there. */
    public function delete(array $c, array $entry): void
    {
        $this->files->locked($c, function () use ($c, $entry): void {
            @unlink($this->file($c, $entry['uid']));
            $this->db->run('DELETE FROM {journal} WHERE uid = ?', [$entry['uid']]);
        });
    }

    /** Reads the files of a campaign again. When it is unclear who can read an entry, only its writer can. */
    public function reindex(array $c): void
    {
        $this->files->locked($c, function () use ($c): void {
            $known = array_column($this->db->all('SELECT * FROM {journal} WHERE campaign_id = ?', [$c['id']]), null, 'uid');
            foreach (glob($this->dir($c) . '/*.md') ?: [] as $file) {
                $uid = basename($file, '.md');
                try {
                    $doc = Document::parse((string) file_get_contents($file));
                } catch (NoteException) {
                    unset($known[$uid]); // kept as it was
                    continue;
                }
                $was = $known[$uid] ?? null;
                unset($known[$uid]);
                $text = fn (string $k): string => is_scalar($doc->meta[$k] ?? null) ? (string) $doc->meta[$k] : '';
                $userId = $was['user_id'] ?? $this->db->value('SELECT id FROM {users} WHERE username = ?', [$text('author')]);
                if (!preg_match('/^[a-z0-9]{12}$/D', $uid) || $userId === null || ($was === null && $this->db->value('SELECT 1 FROM {journal} WHERE uid = ?', [$uid]))) {
                    continue;
                }
                $time = strtotime($text('written') . ' UTC') ?: filemtime($file);
                $written = $was['created_at'] ?? gmdate('Y-m-d H:i:s', $time);
                $this->index($uid, (int) $c['id'], (int) $userId, isset(self::READERS[$text('readers')]) ? $text('readers') : 'me', mb_substr($text('title'), 0, 150) ?: 'Untitled', $doc->body, $written, $was['shared_at'] ?? $written);
            }
            foreach ($known as $uid => $_) {
                $this->db->run('DELETE FROM {journal} WHERE uid = ?', [(string) $uid]);
            }
        });
    }

    private function index(string $uid, int $campaignId, int $userId, string ...$rest): void
    {
        $this->db->run('REPLACE INTO {journal} (uid, campaign_id, user_id, readers, title, body, created_at, shared_at) VALUES (?,?,?,?,?,?,?,?)', [$uid, $campaignId, $userId, ...$rest]);
    }

    private function dir(array $c): string
    {
        return $this->files->dir($c) . "/.journals/{$c['slug']}"; // dot folders are never read as notes
    }

    private function file(array $c, string $uid): string
    {
        return $this->dir($c) . "/$uid.md";
    }

    private function newUid(): string
    {
        do {
            $uid = bin2hex(random_bytes(6));
        } while ($this->db->value('SELECT 1 FROM {journal} WHERE uid = ?', [$uid]));
        return $uid;
    }
}
