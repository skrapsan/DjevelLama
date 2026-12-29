<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\HttpError;
use DjevelLama\Notes\Viewer;

abstract class Controller
{
    public const ROLES = ['gm' => 'Game master', 'cogm' => 'Co-game master', 'player' => 'Player', 'observer' => 'Observer'];

    public function __construct(protected App $app)
    {
    }

    /**
     * The campaign, the user's real role and what they currently see.
     * Someone who is not a member gets the same answer as for a missing campaign.
     */
    protected function campaign(string $slug): array
    {
        $user = $this->app->auth->requireUser();
        $c = $this->app->db->one('SELECT c.*, w.slug AS world_slug, w.name AS world_name, m.role FROM {campaigns} c
            JOIN {worlds} w ON w.id = c.world_id JOIN {members} m ON m.campaign_id = c.id AND m.user_id = ? WHERE c.slug = ?', [$user['id'], $slug]);
        if (!$c) {
            throw App::notFound();
        }
        $c['is_gm'] = in_array($c['role'], ['gm', 'cogm'], true);
        $c['members'] = $this->app->db->all('SELECT u.id, u.username, u.picture, m.role FROM {members} m JOIN {users} u ON u.id = m.user_id WHERE m.campaign_id = ? ORDER BY m.role, u.username', [$c['id']]);
        $c['players'] = array_values(array_filter($c['members'], fn ($m) => $m['role'] === 'player'));
        $c['view_as'] = null;
        $c['viewer'] = Viewer::forRole($this->app->db, (int) $c['id'], $c['role'], (int) $user['id']);
        $as = $c['is_gm'] ? ($_SESSION['view_as'][$c['id']] ?? null) : null;
        if ($as !== null) {
            $names = [0 => 'the whole party'] + array_column($c['players'], 'username', 'id');
            if (isset($names[$as])) {
                $c['view_as'] = $names[$as];
                $c['view_as_id'] = $as;
                $c['viewer'] = new Viewer($this->app->db, (int) $c['id'], false, $as);
            }
        }
        $c['can_edit'] = $c['is_gm'] && $c['view_as'] === null;
        return $c;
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
        return $this->app->db->one('SELECT i.*, c.name, c.slug FROM {invites} i JOIN {campaigns} c ON c.id = i.campaign_id WHERE i.token_hash = ? AND i.expires_at > UTC_TIMESTAMP()', [hash('sha256', $token)])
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
}
