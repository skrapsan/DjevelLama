<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\{App, ThemeMaker, Themes};
use DjevelLama\Http\{HttpError, Redirect};
use DjevelLama\Notes\NoteException;

/** Choosing a theme for a campaign or a world, for oneself, or for the site, and making themes for a world. */
final class ThemeController extends Controller
{
    /** The browser makes the picture smaller before it is sent. */
    private const MAX_BYTES = 3_000_000;
    /** Stands for the address of the picture in a preview, since one that is just chosen has none yet. */
    private const PICTURE = 'PICTURE';

    /** For the game master of a campaign, or the owner of a world. */
    public function place(string $where): void
    {
        $c = $this->campaignAsGm($where);
        if ($c['is_library']) {
            throw App::notFound(); // entries are read in campaigns, which have their own
        }
        if (!$this->decides($c)) {
            throw new HttpError(403, $c['is_world'] ? 'Only the owner of the world can change this.' : 'Only the game master can change this.');
        }
        $this->choose($c, $this->chosen($c));
        $this->done("/$where/settings#theme");
    }

    public function own(): void
    {
        $u = $this->app->auth->requireUser();
        $this->app->db->run('UPDATE {users} SET theme = ? WHERE id = ?', [$this->chosen(), $u['id']]);
        $this->done('/account#theme');
    }

    public function site(): void
    {
        $this->app->auth->requireAdmin();
        $this->app->settings->set('theme', $this->chosen() ?? Themes::PLAIN);
        $this->done('/admin#theme');
    }

    // ---- Making themes ---------------------------------------------------

    public function form(string $where, string $id = ''): void
    {
        $c = $this->maker($where);
        $from = Themes::valid(App::query('from')) ? App::query('from') : Themes::PLAIN;
        $t = $id === '' ? ThemeMaker::from($from) + ['hash' => ''] : $this->app->themes->get($c, $id) ?? throw App::notFound();
        $this->edit($c, $id, $t, '', $from);
    }

    public function save(string $where, string $id = ''): void
    {
        $c = $this->maker($where);
        $old = $id === '' ? ThemeMaker::from(Themes::PLAIN) : $this->app->themes->get($c, $id) ?? throw App::notFound();
        $t = ThemeMaker::clean($_POST, $old);
        $word = 'own:' . $id;
        try {
            if ($id !== '' && App::post('action') === 'delete') {
                $this->app->themes->delete($c, $id, App::post('hash'));
                $this->app->db->run('UPDATE {worlds} SET theme = NULL WHERE id = ? AND theme = ?', [$c['world_id'], $word]);
                $this->app->db->run('UPDATE {campaigns} SET theme = NULL WHERE world_id = ? AND theme = ?', [$c['world_id'], $word]);
                App::flash("Deleted the theme “{$old['name']}”.");
                throw new Redirect("/$where/settings#theme");
            }
            $sent = $_FILES['image'] ?? null;
            $upload = is_array($sent) && ($sent['error'] ?? null) !== UPLOAD_ERR_NO_FILE ? self::uploaded($sent, self::MAX_BYTES) : null;
            $new = $id === '';
            $id = $this->app->themes->save($c, $new ? null : $id, $t, App::post('name'), App::post('hash'), $upload, App::post('remove') === '1');
        } catch (NoteException $e) {
            http_response_code(422);
            $this->edit($c, $id, ['name' => mb_substr(App::post('name'), 0, 60), 'hash' => App::post('hash')] + $t, $e->getMessage());
            return;
        }
        $use = App::post('use') === '1' && $this->decides($c);
        if ($use) {
            $this->choose($c, "own:$id");
        }
        App::flash($use ? 'Theme saved, and in use.' : 'Theme saved.');
        throw new Redirect("/$where/theme/edit/$id");
    }

    /** What the theme in the form would look like: a value for every name, and what is hard to read. */
    public function preview(string $where): void
    {
        $this->maker($where);
        $t = ThemeMaker::clean($_POST, ThemeMaker::from(Themes::PLAIN));
        $t['picture'] = App::post('has_picture') === '1' ? self::PICTURE : '';
        header('Content-Type: application/json');
        echo json_encode(['values' => ThemeMaker::values($t, $t['picture']), 'warnings' => ThemeMaker::warnings($t)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function edit(array $c, string $id, array $t, string $error, string $from = Themes::PLAIN): void
    {
        $used = $id === '' ? [] : array_column($this->app->db->all('SELECT name FROM {worlds} WHERE id = ? AND theme = ? UNION ALL SELECT name FROM {campaigns} WHERE world_id = ? AND theme = ?', [$c['world_id'], "own:$id", $c['world_id'], "own:$id"]), 'name');
        $this->app->render('theme_edit', ['title' => $id === '' ? 'New theme' : "Change {$t['name']}", 'ctx' => $c, 'id' => $id, 'made' => $t, 'error' => $error, 'from' => $from, 'used' => $used, 'picture' => $id === '' ? '' : self::address($c['path'], $id, $t), 'decides' => $this->decides($c),
            'inUse' => $id !== '' && $c['theme'] === "own:$id", 'warnings' => ThemeMaker::warnings($t)]);
    }

    // ---- What browsers fetch ---------------------------------------------

    public function css(string $where, string $id): void
    {
        $c = $this->reader($where, $id);
        $t = $this->app->themes->get($c, $id) ?? throw App::notFound();
        $this->keep(App::query('v') === substr($t['hash'], 0, 12));
        header('Content-Type: text/css; charset=utf-8');
        echo ThemeMaker::css($t, self::address($where, $id, $t));
    }

    public function picture(string $where, string $id): void
    {
        $c = $this->reader($where, $id);
        $name = $this->app->themes->get($c, $id)['picture'] ?? '';
        $file = $name === '' ? null : $this->app->themes->picture($c, $name);
        $info = $file === null ? false : @getimagesize($file);
        if (!$info) {
            throw App::notFound();
        }
        $this->keep(App::query('v') === self::version($name));
        header('Content-Type: ' . $info['mime']);
        header('Content-Length: ' . filesize($file));
        readfile($file);
    }

    /** The address of a theme's picture, which is a new one when the picture changes. */
    private static function address(string $where, string $id, array $t): string
    {
        return $t['picture'] === '' ? '' : url("/$where/theme/picture/$id") . '?v=' . self::version($t['picture']);
    }

    private static function version(string $name): string
    {
        return substr(pathinfo($name, PATHINFO_FILENAME), -12);
    }

    /** The address changes with the content, so a browser can keep it. */
    private function keep(bool $forever): void
    {
        session_write_close();
        header_remove('Pragma');
        header_remove('Expires');
        header('Cache-Control: private, ' . ($forever ? 'max-age=31536000, immutable' : 'no-cache'));
    }

    /** A campaign, world or public wiki whose theme someone may fetch. Only those who make themes can fetch one that is not in use there. */
    private function reader(string $where, string $id): array
    {
        if (str_starts_with($where, 'wiki/')) {
            $me = (int) ($this->app->auth->user()['id'] ?? 0);
            $w = $this->app->db->one("SELECT w.id AS world_id, w.slug AS world_slug, w.theme, w.wiki_on OR w.owner_id = ? OR EXISTS (SELECT 1 FROM {world_editors} x WHERE x.world_id = w.id AND x.user_id = ?)
                OR EXISTS (SELECT 1 FROM {campaigns} c JOIN {members} m ON m.campaign_id = c.id WHERE c.world_id = w.id AND m.user_id = ? AND m.role IN ('gm','cogm')) AS may
                FROM {worlds} w WHERE w.slug = ? AND w.is_library = 0 AND w.deleted_at IS NULL", [$me, $me, $me, substr($where, 5)]);
            return $w && $w['may'] && $w['theme'] === "own:$id" ? $w : throw App::notFound();
        }
        $c = $this->campaign($where, false); // also for a game master who sees the campaign as a player
        if (!$c['is_gm'] && !in_array("own:$id", [$c['theme'], $c['world_theme'] ?? null], true)) {
            throw App::notFound();
        }
        return $c;
    }

    // ----------------------------------------------------------------------

    private function maker(string $where): array
    {
        $c = $this->campaignAsGm($where);
        return $c['is_library'] ? throw App::notFound() : $c;
    }

    private function decides(array $c): bool
    {
        return in_array($c['role'], ['gm', 'owner'], true);
    }

    private function choose(array $c, ?string $theme): void
    {
        $c['is_world'] ? $this->app->db->run('UPDATE {worlds} SET theme = ? WHERE id = ?', [$theme, $c['world_id']])
            : $this->app->db->run('UPDATE {campaigns} SET theme = ? WHERE id = ?', [$theme, $c['id']]);
    }

    /** @param ?array $c where themes made for the world can be chosen too */
    private function chosen(?array $c = null): ?string
    {
        $id = App::post('theme');
        $own = $c === null ? null : Themes::own($id);
        return $id === '' ? null : (Themes::valid($id) || ($own !== null && $this->app->themes->get($c, $own) !== null) ? $id : throw new HttpError(422, 'Choose one of the themes.'));
    }

    private function done(string $to): never
    {
        App::flash('Theme saved.');
        throw new Redirect($to);
    }
}
