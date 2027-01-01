<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\{App, Providers};
use DjevelLama\Http\Redirect;
use DjevelLama\Notes\NoteException;

final class AdminController extends Controller
{
    public function index(): void
    {
        $me = $this->app->auth->requireAdmin();
        $users = $this->app->db->all('SELECT u.*, (SELECT COUNT(*) FROM {members} m WHERE m.user_id = u.id) AS campaigns FROM {users} u ORDER BY u.username');
        // Only what identifies a campaign. What is in it is for its members alone.
        $campaigns = $this->app->db->all("SELECT c.name, c.slug, w.name AS world_name,
            (SELECT GROUP_CONCAT(u.username ORDER BY u.username SEPARATOR ', ') FROM {members} m JOIN {users} u ON u.id = m.user_id WHERE m.campaign_id = c.id AND m.role = 'gm') AS gms,
            (SELECT m.role FROM {members} m WHERE m.campaign_id = c.id AND m.user_id = ?) AS my_role
            FROM {campaigns} c JOIN {worlds} w ON w.id = c.world_id AND w.deleted_at IS NULL ORDER BY c.name, c.id", [$me['id']]);
        $this->app->render('admin', ['campaigns' => $campaigns, 'title' => 'Administration', 'users' => $users, 'logins' => array_map(fn ($id) => $this->app->settings->get("{$id}_id"), array_combine($p = array_keys(Providers::NAMES), $p)), 'here' => $this->siteUrl(), 'waiting' => $this->app->signUps->waiting(), 'signUp' => $this->app->settings->get('sign_up') === 'on',
            'from' => $this->app->settings->get('mail_from'), 'siteUrl' => $this->app->settings->get('site_url'), 'host' => preg_replace('/^www\.|:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''),
            'database' => $this->app->db->value('SELECT VERSION()')]);
    }

    public function createUser(): void
    {
        $this->app->auth->requireAdmin();
        try {
            $u = $this->app->auth->createUser(App::post('username'), App::post('password'));
            App::flash("Created the account {$u['username']}.");
        } catch (NoteException $e) {
            App::flash($e->getMessage());
        }
        throw new Redirect('/admin');
    }

    public function updateUser(string $id): void
    {
        $me = $this->app->auth->requireAdmin();
        $u = $this->app->db->one('SELECT * FROM {users} WHERE id = ?', [$id]) ?? throw App::notFound();
        $action = App::post('action');
        if ($action === 'password') {
            try {
                $this->app->auth->setPassword((int) $id, App::post('password'));
                App::flash("Set a new password for {$u['username']}.");
            } catch (NoteException $e) {
                App::flash($e->getMessage());
            }
        } elseif ((int) $id === (int) $me['id']) {
            App::flash('You cannot disable or demote your own account.');
        } elseif ($action === 'toggle_active') {
            $this->app->db->run('UPDATE {users} SET is_active = 1 - is_active WHERE id = ?', [$id]);
            App::flash($u['is_active'] ? "Disabled {$u['username']}." : "Enabled {$u['username']}.");
        } elseif ($action === 'toggle_admin') {
            $this->app->db->run('UPDATE {users} SET is_admin = 1 - is_admin WHERE id = ?', [$id]);
            App::flash($u['is_admin'] ? "{$u['username']} is no longer an administrator." : "{$u['username']} is now an administrator.");
        }
        throw new Redirect('/admin');
    }
}
