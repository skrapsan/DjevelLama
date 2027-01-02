<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\{App, Themes};
use DjevelLama\Http\{HttpError, Redirect};

/** Choosing a theme for a campaign or a world, for oneself, or for the site. */
final class ThemeController extends Controller
{
    /** For the game master of a campaign, or the owner of a world. */
    public function place(string $where): void
    {
        $c = $this->campaignAsGm($where);
        if ($c['is_library']) {
            throw App::notFound(); // entries are read in campaigns, which have their own
        }
        if (!in_array($c['role'], ['gm', 'owner'], true)) {
            throw new HttpError(403, $c['is_world'] ? 'Only the owner of the world can change this.' : 'Only the game master can change this.');
        }
        $c['is_world'] ? $this->app->db->run('UPDATE {worlds} SET theme = ? WHERE id = ?', [$this->chosen(), $c['world_id']])
            : $this->app->db->run('UPDATE {campaigns} SET theme = ? WHERE id = ?', [$this->chosen(), $c['id']]);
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

    private function chosen(): ?string
    {
        $id = App::post('theme');
        return $id === '' ? null : (Themes::valid($id) ? $id : throw new HttpError(422, 'Choose one of the themes.'));
    }

    private function done(string $to): never
    {
        App::flash('Theme saved.');
        throw new Redirect($to);
    }
}
