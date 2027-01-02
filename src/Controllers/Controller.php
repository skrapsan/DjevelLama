<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\HttpError;
use DjevelLama\Notes\{ImageCleaner, NoteException, Types, Viewer};

abstract class Controller
{
    public const ROLES = ['gm' => 'Game master', 'cogm' => 'Co-game master', 'player' => 'Player', 'observer' => 'Observer'];

    public function __construct(protected App $app)
    {
    }

    /**
     * The campaign, the user's real role and what they currently see.
     * Someone who is not a member gets the same answer as for a missing campaign.
     *
     * @param string $where 'c/' and the campaign's address name, or 'w/' and that of a world or a library. After a campaign's, '/rules/' and that of a
     *     library it uses gives the library as the campaign sees it, which nobody can change there.
     * @param int|bool $as who a game master sees the campaign as: true for whom they have chosen, false for themselves, or the id of a player, 0 being the whole party
     */
    protected function campaign(string $where, int|bool $as = true): array
    {
        [$kind, $slug, , $library] = explode('/', $where) + [2 => '', 3 => ''];
        $where = "$kind/$slug";
        if ($kind === 'w') {
            return $this->world($slug);
        }
        $user = $this->app->auth->requireUser();
        $c = $this->app->db->one('SELECT c.*, w.slug AS world_slug, w.name AS world_name, w.wiki_on, w.theme AS world_theme, m.role, (SELECT f.round FROM {fights} f WHERE f.campaign_id = c.id) AS fight_round FROM {campaigns} c
            JOIN {worlds} w ON w.id = c.world_id JOIN {members} m ON m.campaign_id = c.id AND m.user_id = ? WHERE c.slug = ? AND w.deleted_at IS NULL', [$user['id'], $slug]);
        if (!$c) {
            throw App::notFound();
        }
        $c += ['path' => $where, 'is_world' => false, 'is_library' => false, 'edits_world' => $this->editsWorld((int) $c['world_id'], (int) $user['id'])];
        $c['is_gm'] = in_array($c['role'], ['gm', 'cogm'], true);
        $c['members'] = $this->app->db->all('SELECT u.id, u.username, u.picture, m.role FROM {members} m JOIN {users} u ON u.id = m.user_id WHERE m.campaign_id = ? ORDER BY m.role, u.username', [$c['id']]);
        $c['players'] = array_values(array_filter($c['members'], fn ($m) => $m['role'] === 'player'));
        $c['view_as'] = null;
        $c['viewer'] = Viewer::forRole($this->app->db, (int) $c['id'], $c['role'], (int) $user['id'], $this->app->fields->ruler($c));
        $as = $c['is_gm'] && $as !== false ? ($as === true ? $_SESSION['view_as'][$c['id']] ?? null : $as) : null;
        if ($as !== null) {
            $names = [0 => 'the whole party'] + array_column($c['players'], 'username', 'id');
            if (isset($names[$as])) {
                $c['view_as'] = $names[$as];
                $c['view_as_id'] = $as;
                $c['viewer'] = new Viewer($this->app->db, (int) $c['id'], false, $as, $this->app->fields->ruler($c));
            }
        }
        $c['can_edit'] = $c['can_reveal'] = $c['is_gm'] && $c['view_as'] === null;
        $c['unread'] = $c['view_as'] === null ? $this->app->talk->unread($c, (int) $user['id']) : 0;
        $c['libraries'] = $this->libraries($c, (int) $user['id']);
        if ($library === '') {
            return $c;
        }
        $x = array_find($c['libraries'], fn ($l) => $l['world_slug'] === $library && $l['viewer']->seesAny());
        // For a game master who sees what others see, the page explains that it is hidden.
        $x ??= $c['is_gm'] ? array_find($c['libraries'], fn ($l) => $l['world_slug'] === $library) : null;
        return ['campaign' => $c] + ($x ?? throw App::notFound());
    }

    /**
     * The rules libraries a campaign uses. Each has the same fields as a campaign, with its id, so its reveals count, but the world_id of the library.
     *
     * @return list<array>
     */
    private function libraries(array $c, int $userId): array
    {
        $out = [];
        foreach ($this->app->db->all('SELECT w.id, w.slug, w.name, w.picture, w.game_system, x.open_types, (w.owner_id = ? OR EXISTS (SELECT 1 FROM {world_editors} e WHERE e.world_id = w.id AND e.user_id = ?)) AS edits
            FROM {campaign_libraries} x JOIN {worlds} w ON w.id = x.library_id WHERE w.deleted_at IS NULL AND x.campaign_id = ? ORDER BY w.name, w.id', [$userId, $userId, $c['id']]) as $w) {
            $l = ['world_id' => $w['id'], 'world_slug' => $w['slug'], 'world_name' => $w['name'], 'name' => $w['name'], 'picture' => $w['picture'], 'summary' => '', 'game_system' => $w['game_system'],
                'path' => "{$c['path']}/rules/{$w['slug']}", 'is_library' => true, 'edits_library' => (bool) $w['edits'], 'open_types' => array_values(array_filter(explode(',', $w['open_types']), Types::valid(...))),
                'can_edit' => false, 'edits_world' => false, 'wiki_on' => 0, 'calendar_uid' => null, 'today_year' => null, 'today_month' => null, 'today_day' => null, 'members' => []]
                + array_intersect_key($c, array_flip(['id', 'slug', 'role', 'is_gm', 'is_world', 'can_reveal', 'players', 'view_as', 'view_as_id']));
            $l['viewer'] = new Viewer($this->app->db, (int) $c['id'], $c['can_reveal'], $c['view_as_id'] ?? ($c['role'] === 'player' ? $userId : 0), $this->app->fields->ruler($l), [(int) $w['id'], $l['open_types']]);
            $out[] = $l;
        }
        return $out;
    }

    /**
     * A world on its own, for its owner and editors. It has the same fields as a campaign, but no campaign has its id,
     * so everything that belongs to a campaign is left out.
     */
    private function world(string $slug): array
    {
        $user = $this->app->auth->requireUser();
        $w = $this->app->db->one("SELECT w.id, w.name, w.picture, w.wiki_on, w.is_library, w.is_shared, w.game_system, w.theme, IF(w.owner_id = ?, 'owner', 'editor') AS role FROM {worlds} w
            WHERE w.slug = ? AND w.deleted_at IS NULL AND (w.owner_id = ? OR EXISTS (SELECT 1 FROM {world_editors} x WHERE x.world_id = w.id AND x.user_id = ?))", [$user['id'], $slug, $user['id'], $user['id']]) ?? throw App::notFound();
        return ['id' => 0, 'world_id' => $w['id'], 'slug' => '', 'path' => "w/$slug", 'name' => $w['name'], 'picture' => $w['picture'], 'summary' => '', 'world_slug' => $slug, 'world_name' => $w['name'], 'role' => $w['role'], 'wiki_on' => $w['wiki_on'], 'game_system' => $w['game_system'], 'theme' => $w['theme'],
            'calendar_uid' => null, 'today_year' => null, 'today_month' => null, 'today_day' => null, 'is_world' => true, 'is_library' => (bool) $w['is_library'], 'is_shared' => (bool) $w['is_shared'], 'edits_world' => true, 'is_gm' => true, 'can_edit' => true, 'can_reveal' => !$w['is_library'], 'libraries' => [],
            'members' => [], 'players' => [], 'view_as' => null, 'viewer' => new Viewer($this->app->db, 0, true, 0)];
    }

    /** Whether someone is the owner or an editor of a world. */
    protected function editsWorld(int $worldId, int $userId): bool
    {
        return (bool) $this->app->db->value('SELECT 1 FROM {worlds} w WHERE w.id = ? AND w.deleted_at IS NULL AND (w.owner_id = ? OR EXISTS (SELECT 1 FROM {world_editors} x WHERE x.world_id = w.id AND x.user_id = ?))', [$worldId, $userId, $userId]);
    }

    /** @return list<array> the worlds with a public wiki that is on, and how many notes it has */
    protected function wikis(): array
    {
        return $this->app->db->all("SELECT w.id, w.slug, w.name, w.picture, (SELECT COUNT(*) FROM {notes} n JOIN {public_reveals} p ON p.note_uid = n.uid AND p.campaign_id = COALESCE(n.campaign_id, 0) AND p.secret_key = ''
            WHERE n.world_id = w.id) AS notes FROM {worlds} w WHERE w.wiki_on = 1 AND w.is_library = 0 AND w.deleted_at IS NULL ORDER BY w.name");
    }

    /** @return list<array> the campaigns of this world, or those that use this library, that the user is in, with their role */
    protected function campaignsIn(array $c): array
    {
        return $this->app->db->all('SELECT c.id, c.name, c.slug, c.picture, c.summary, m.role FROM {campaigns} c JOIN {worlds} w ON w.id = c.world_id AND w.deleted_at IS NULL JOIN {members} m ON m.campaign_id = c.id WHERE ' . ($c['is_library'] ? 'EXISTS (SELECT 1 FROM {campaign_libraries} x WHERE x.campaign_id = c.id AND x.library_id = ?)' : 'c.world_id = ?') . ' AND m.user_id = ? ORDER BY c.name', [$c['world_id'], $this->app->auth->user()['id']]);
    }

    /** @return list<array> the libraries a note can be copied to. Dates and sessions belong to a world. */
    protected function librariesFor(array $note): array
    {
        $me = $this->app->auth->user()['id'];
        return in_array($note['type'], ['calendar', 'event', 'session'], true) ? [] : $this->app->db->all('SELECT w.id, w.slug, w.name FROM {worlds} w WHERE w.is_library = 1 AND w.deleted_at IS NULL
            AND (w.owner_id = ? OR EXISTS (SELECT 1 FROM {world_editors} e WHERE e.world_id = w.id AND e.user_id = ?)) ORDER BY w.name, w.id', [$me, $me]);
    }

    /** For everything that writes or shows unfiltered notes. */
    protected function campaignAsGm(string $slug): array
    {
        $c = $this->campaign($slug);
        if (!$c['is_gm']) {
            throw App::notFound();
        }
        return $c;
    }

    /** Members, invites and settings belong to the game master alone. */
    protected function campaignAsOwner(string $slug): array
    {
        $c = $this->campaign($slug);
        if ($c['role'] !== 'gm') {
            throw new HttpError(403, 'Only the game master can change this.');
        }
        return $c;
    }

    protected function invite(string $token): array
    {
        return $this->app->db->one('SELECT i.*, c.name, c.slug FROM {invites} i JOIN {campaigns} c ON c.id = i.campaign_id JOIN {worlds} w ON w.id = c.world_id AND w.deleted_at IS NULL WHERE i.token_hash = ? AND i.expires_at > UTC_TIMESTAMP()', [hash('sha256', $token)])
            ?? throw new HttpError(404, 'This invite link has expired or been withdrawn. Ask your game master for a new one.');
    }

    /** The address the site is open at right now, for administrators to save. */
    protected function siteUrl(): string
    {
        $url = (App::isHttps() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '') . App::$base;
        if (!preg_match('#^https?://[a-z0-9.-]+(:\d+)?(/[^\s<>"]*)?$#iD', $url)) {
            throw new HttpError(400, 'Open this page with the normal address of the site and try again.');
        }
        return $url;
    }

    /** What someone who asks for an account writes about themselves. */
    protected static function message(): string
    {
        return trim(str_replace("\r\n", "\n", App::post('message')));
    }

    protected static function waitUntil(float $time): void
    {
        usleep(max(0, (int) (($time - microtime(true)) * 1e6)));
    }

    protected function sendImage(string $file, string $mime, string $id): void
    {
        session_write_close(); // lets the browser fetch several pictures at once
        // The browser may keep a copy, but must ask every time, so hiding it again takes effect.
        $tag = '"' . $id . '-' . filemtime($file) . '-' . filesize($file) . '"';
        header('Cache-Control: private, no-cache');
        header_remove('Pragma');
        header_remove('Expires');
        header("ETag: $tag");
        if (str_contains($_SERVER['HTTP_IF_NONE_MATCH'] ?? '', trim($tag, '"'))) {
            http_response_code(304);
            return;
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($file));
        header('Content-Disposition: inline');
        readfile($file);
    }

    protected function addWorld(string $name, int $ownerId, ?string $system = null, bool $library = false): int
    {
        return $this->app->db->insert('INSERT INTO {worlds} (slug, name, owner_id, game_system, is_library, created_at) VALUES (?,?,?,?,?,UTC_TIMESTAMP())', [$this->slug('worlds', $name), $name, $ownerId, $system, (int) $library]);
    }

    /** The address changes with the content, so a browser can keep it. */
    protected function keep(bool $forever): void
    {
        session_write_close();
        header_remove('Pragma');
        header_remove('Expires');
        header('Cache-Control: private, ' . ($forever ? 'max-age=31536000, immutable' : 'no-cache'));
    }

    /** Files that wait in data/imports for an answer are kept for a day. */
    protected function tidyImports(): void
    {
        foreach (glob("{$this->app->dataDir}/imports/*.zip*") ?: [] as $file) {
            if (filemtime($file) < time() - 86400) {
                @unlink($file);
            }
        }
    }

    /** @return array{tmp_name:string,name:string} the uploaded ZIP file */
    protected static function sentFile(string $tooLarge): array
    {
        $file = $_FILES['file'] ?? null;
        $error = is_array($file) && is_int($file['error']) ? $file['error'] : UPLOAD_ERR_INI_SIZE;
        return $error === UPLOAD_ERR_OK ? $file : throw new NoteException(match ($error) {
            UPLOAD_ERR_NO_FILE => 'Choose a file first.',
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => $tooLarge,
            default => 'The file did not arrive in one piece. Try again.',
        });
    }

    /** @return array{string,string} an uploaded picture, without what a camera writes in it, and what kind it is */
    protected static function uploaded(mixed $upload, int $most): array
    {
        $error = is_array($upload) && is_int($upload['error']) ? $upload['error'] : UPLOAD_ERR_INI_SIZE;
        if ($error === UPLOAD_ERR_NO_FILE) {
            throw new NoteException('Choose a picture first.');
        }
        if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($error === UPLOAD_ERR_OK && $upload['size'] > $most)) {
            throw new NoteException('The picture is too large. It can be up to ' . intdiv($most, 1_000_000) . ' MB.');
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new NoteException('The picture did not arrive in one piece. Try again.');
        }
        $mime = @getimagesize($upload['tmp_name'])['mime'] ?? '';
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new NoteException('Only JPEG, PNG and WebP pictures can be used here.');
        }
        return [ImageCleaner::clean((string) file_get_contents($upload['tmp_name']), $mime), $mime];
    }

    /** A new world is shown a question about its random tables until someone answers. */
    protected function askAboutTables(int $worldId): void
    {
        $this->app->db->run('UPDATE {worlds} SET ask_tables = 1 WHERE id = ?', [$worldId]);
    }

    /** The game system chosen in a form, or null for none. */
    protected function gameSystem(array $c): ?string
    {
        return isset($this->app->fields->sets($c)[App::post('system')]) ? App::post('system') : (isset($_POST['system']) ? null : $c['game_system']);
    }

    protected static function validName(string $name): bool
    {
        return $name !== '' && mb_strlen($name) <= 120;
    }

    protected function slug(string $table, string $name): string
    {
        $s = strtr(mb_strtolower($name), ['æ' => 'ae', 'ø' => 'o', 'å' => 'a', 'ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'é' => 'e', 'è' => 'e', 'ß' => 'ss', "'" => '', '’' => '']);
        $s = substr(trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-'), 0, 60) ?: 'untitled';
        for ($i = 1, $try = $s; $this->app->db->value("SELECT 1 FROM {{$table}} WHERE slug = ?", [$try]); $try = $s . '-' . ++$i);
        return $try;
    }
}
