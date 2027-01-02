<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\{App, WorldTrash};
use DjevelLama\Http\{HttpError, Redirect};
use DjevelLama\Notes\Systems;

/** Worlds themselves. Their notes, pictures and so on use the same pages as those of campaigns. */
final class WorldController extends Controller
{
    public function createForm(string $error = ''): void
    {
        $this->app->auth->requireUser();
        $this->app->render('world_new', ['title' => 'New world', 'error' => $error]);
    }

    public function create(): void
    {
        $u = $this->app->auth->requireUser();
        $name = trim(App::post('name'));
        if (!self::validName($name)) {
            http_response_code(422);
            $this->createForm('Give the world a name of up to 120 characters.');
            return;
        }
        $id = $this->addWorld($name, (int) $u['id'], isset(Systems::all()[App::post('system')]) ? App::post('system') : null);
        $this->askAboutTables($id);
        throw new Redirect('/w/' . $this->app->db->value('SELECT slug FROM {worlds} WHERE id = ?', [$id]));
    }

    public function libraryForm(string $error = ''): void
    {
        $this->app->auth->requireUser();
        $this->app->render('library_new', ['title' => 'New rules library', 'error' => $error]);
    }

    public function createLibrary(): void
    {
        $u = $this->app->auth->requireUser();
        $name = trim(App::post('name'));
        if (!self::validName($name)) {
            http_response_code(422);
            $this->libraryForm('Give the library a name of up to 120 characters.');
            return;
        }
        $id = $this->addWorld($name, (int) $u['id'], isset(Systems::all()[App::post('system')]) ? App::post('system') : null, true);
        throw new Redirect('/w/' . $this->app->db->value('SELECT slug FROM {worlds} WHERE id = ?', [$id]));
    }

    /** Lets every game master here use a library, or only those who edit it. */
    public function share(string $slug): void
    {
        $c = $this->worldAsOwner($slug);
        if (!$c['is_library']) {
            throw App::notFound();
        }
        $on = App::post('on') === '1';
        $this->app->db->run('UPDATE {worlds} SET is_shared = ? WHERE id = ?', [(int) $on, $c['world_id']]);
        App::flash($on ? 'Every game master here can now use this library.' : 'Only you and the editors can add this library to campaigns now. Campaigns that already use it keep it.');
        throw new Redirect("/$slug/settings");
    }

    public function settings(string $slug): void
    {
        $c = $this->campaignAsGm($slug);
        $me = (int) $this->app->auth->user()['id'];
        $this->app->render('world_settings', ['systems' => $this->app->fields->sets($c), 'title' => 'Editors and settings', 'ctx' => $c, 'uses' => (int) $this->app->db->value('SELECT COUNT(*) FROM {campaign_libraries} WHERE library_id = ?', [$c['world_id']]), 'people' => $this->app->db->all('SELECT u.id, u.username, u.picture, u.id = w.owner_id AS is_owner FROM {worlds} w
                JOIN {users} u ON u.id = w.owner_id OR EXISTS (SELECT 1 FROM {world_editors} x WHERE x.world_id = w.id AND x.user_id = u.id) WHERE w.id = ? ORDER BY is_owner DESC, u.username', [$c['world_id']]),
            'known' => $c['role'] !== 'owner' ? [] : array_column($this->app->db->all('SELECT DISTINCT u.username FROM {members} a JOIN {members} b ON b.campaign_id = a.campaign_id JOIN {users} u ON u.id = b.user_id
                WHERE a.user_id = ? AND u.id <> ? AND u.is_active = 1 ORDER BY u.username', [$me, $me]), 'username')]);
    }

    public function updateSettings(string $slug): void
    {
        $c = $this->worldAsOwner($slug);
        $name = trim(App::post('name'));
        if (!self::validName($name)) {
            throw new HttpError(422, 'Names need 1 to 120 characters.');
        }
        $this->app->db->run('UPDATE {worlds} SET name = ?, game_system = ? WHERE id = ?', [$name, $this->gameSystem($c), $c['world_id']]);
        App::flash('Settings saved.');
        throw new Redirect("/$slug/settings");
    }

    public function deleteForm(string $slug, string $error = ''): void
    {
        $c = $this->worldAsOwner($slug);
        $db = $this->app->db;
        $this->app->render('world_delete', ['title' => 'Delete', 'ctx' => $c, 'error' => $error, 'notes' => (int) $db->value('SELECT COUNT(*) FROM {notes} WHERE world_id = ?', [$c['world_id']]),
            'pictures' => (int) $db->value('SELECT COUNT(*) FROM {images} WHERE world_id = ?', [$c['world_id']]),
            'campaigns' => $db->all("SELECT c.name, (SELECT COUNT(*) FROM {members} m WHERE m.campaign_id = c.id) AS people,
                (SELECT GROUP_CONCAT(u.username ORDER BY u.username SEPARATOR ', ') FROM {members} m JOIN {users} u ON u.id = m.user_id WHERE m.campaign_id = c.id AND m.role = 'gm') AS gms
                FROM {campaigns} c WHERE " . ($c['is_library'] ? 'EXISTS (SELECT 1 FROM {campaign_libraries} x WHERE x.campaign_id = c.id AND x.library_id = ?)' : 'c.world_id = ?') . ' ORDER BY c.name', [$c['world_id']])]);
    }

    /** Hides a world or library from everyone. It is not gone until later. */
    public function delete(string $slug): void
    {
        $c = $this->worldAsOwner($slug);
        $plain = fn (string $s): string => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $s)));
        if ($plain(App::post('name')) !== $plain($c['name'])) {
            http_response_code(422);
            $this->deleteForm($slug, 'That is not the name. Nothing has been deleted.');
            return;
        }
        $this->app->worldTrash->delete((int) $c['world_id']);
        App::flash("{$c['name']} is deleted. You can restore it for " . WorldTrash::DAYS . ' days.');
        throw new Redirect('/worlds/deleted');
    }

    public function deleted(): void
    {
        $u = $this->app->auth->requireUser();
        $this->app->render('worlds_deleted', ['title' => 'Deleted worlds and libraries', 'worlds' => $this->app->worldTrash->of((int) $u['id'])]);
    }

    /** Restores one, or removes it for good. */
    public function decideDeleted(string $id): void
    {
        $u = $this->app->auth->requireUser();
        $w = array_find($this->app->worldTrash->of((int) $u['id']), fn ($w) => (int) $w['id'] === (int) $id) ?? throw App::notFound();
        if (App::post('action') === 'remove') {
            set_time_limit(0);
            $this->app->worldTrash->remove($w);
            App::flash("{$w['name']} is gone for good.");
            throw new Redirect('/worlds/deleted');
        }
        $this->app->worldTrash->restore($w);
        App::flash("{$w['name']} is back.");
        throw new Redirect("/w/{$w['slug']}");
    }

    public function wiki(string $slug): void
    {
        $c = $this->campaignAsGm($slug);
        if ($c['is_library']) {
            throw App::notFound();
        }
        $on = App::post('on') === '1';
        $this->app->db->run('UPDATE {worlds} SET wiki_on = ? WHERE id = ?', [(int) $on, $c['world_id']]);
        App::flash($on ? 'The public wiki is on. Anyone can read what is revealed to everyone.' : 'The public wiki is off.');
        throw new Redirect("/$slug/settings");
    }

    public function addEditor(string $slug): void
    {
        $c = $this->worldAsOwner($slug);
        $u = $this->app->db->one('SELECT u.id, u.username FROM {users} u JOIN {worlds} w ON w.id = ? WHERE u.username = ? AND u.is_active = 1 AND u.id <> w.owner_id', [$c['world_id'], trim(App::post('username'))]);
        if ($u) {
            $this->app->db->run('INSERT IGNORE INTO {world_editors} VALUES (?,?)', [$c['world_id'], $u['id']]);
        }
        App::flash($u ? "{$u['username']} can now edit this " . self::word($c) . '.' : 'Nobody else here has that username.');
        throw new Redirect("/$slug/settings");
    }

    /** The owner removes an editor, or an editor leaves. */
    public function removeEditor(string $slug, string $userId): void
    {
        $c = $this->campaignAsGm($slug);
        $leaves = (int) $userId === (int) $this->app->auth->user()['id'];
        if (!$leaves) {
            $this->worldAsOwner($slug);
        }
        $this->app->db->run('DELETE FROM {world_editors} WHERE world_id = ? AND user_id = ?', [$c['world_id'], $userId]);
        App::flash($leaves ? "You are no longer an editor of {$c['name']}." : 'They can no longer edit this ' . self::word($c) . '.');
        throw new Redirect($leaves ? '/' : "/$slug/settings");
    }

    private static function word(array $c): string
    {
        return $c['is_library'] ? 'library' : 'world';
    }

    private function worldAsOwner(string $slug): array
    {
        $c = $this->campaignAsGm($slug);
        if ($c['role'] !== 'owner') {
            throw new HttpError(403, 'Only the owner of the ' . self::word($c) . ' can change this.');
        }
        return $c;
    }
}
