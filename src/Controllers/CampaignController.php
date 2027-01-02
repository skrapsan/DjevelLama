<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\{HttpError, Redirect};
use DjevelLama\Notes\{CampaignDate, Systems, Types};

final class CampaignController extends Controller
{
    public function dashboard(): void
    {
        if (App::query('login') === 'done' && !$this->app->auth->user()) {
            throw new Redirect('/login?cookies=off');
        }
        $u = $this->app->auth->requireUser();
        $campaigns = $this->app->db->all('SELECT c.*, w.name AS world_name, m.role FROM {campaigns} c JOIN {worlds} w ON w.id = c.world_id
            JOIN {members} m ON m.campaign_id = c.id WHERE m.user_id = ? AND w.deleted_at IS NULL ORDER BY c.name', [$u['id']]);
        $worlds = $this->app->db->all('SELECT w.*, o.username AS owner, (SELECT COUNT(*) FROM {notes} n WHERE n.world_id = w.id AND n.campaign_id IS NULL) AS notes FROM {worlds} w JOIN {users} o ON o.id = w.owner_id
            WHERE w.deleted_at IS NULL AND (w.owner_id = ? OR EXISTS (SELECT 1 FROM {world_editors} x WHERE x.world_id = w.id AND x.user_id = ?)) ORDER BY w.name', [$u['id'], $u['id']]);
        register_shutdown_function(function (): void {
            try {
                $this->app->worldTrash->empty();
            } catch (\Throwable $e) {
                error_log((string) $e);
            }
        });
        $this->app->render('dashboard', ['deleted' => count($this->app->worldTrash->of((int) $u['id'])), 'title' => 'Your campaigns', 'offers' => $this->app->offers->to((int) $u['id']), 'worlds' => array_filter($worlds, fn ($w) => !$w['is_library']), 'libraries' => array_filter($worlds, fn ($w) => $w['is_library']), 'wikis' => $this->wikis(), 'campaigns' => array_filter($campaigns, fn ($c) => $c['archived_at'] === null), 'archived' => array_filter($campaigns, fn ($c) => $c['archived_at'] !== null), 'askForEmail' => $u['email'] === null && $this->app->mail->isOn()]);
    }

    public function createForm(string $error = ''): void
    {
        $u = $this->app->auth->requireUser();
        $this->app->render('campaign_new', ['title' => 'New campaign', 'error' => $error,
            'worlds' => $this->app->db->all("SELECT w.id, w.name, GROUP_CONCAT(c.name ORDER BY c.name SEPARATOR ', ') AS campaigns
                FROM {worlds} w LEFT JOIN {campaigns} c ON c.world_id = w.id WHERE w.owner_id = ? AND w.is_library = 0 AND w.deleted_at IS NULL GROUP BY w.id, w.name ORDER BY w.name", [$u['id']])]);
    }

    public function create(): void
    {
        $u = $this->app->auth->requireUser();
        $db = $this->app->db;
        $name = trim(App::post('name'));
        $worldName = trim(App::post('world_name'));
        $worldId = (int) App::post('world_id');
        $error = match (true) {
            !self::validName($name) => 'Give the campaign a name of up to 120 characters.',
            $worldId === 0 && !self::validName($worldName) => 'Give the new world a name of up to 120 characters, or choose one of your existing worlds.',
            default => '',
        };
        if ($error !== '') {
            http_response_code(422);
            $this->createForm($error);
            return;
        }
        if ($worldId !== 0 && !$db->value('SELECT 1 FROM {worlds} WHERE id = ? AND owner_id = ? AND is_library = 0 AND deleted_at IS NULL', [$worldId, $u['id']])) {
            throw App::notFound();
        }
        $system = App::post('system');
        $slug = $db->transaction(function () use ($db, $u, $name, $worldName, $worldId, $system): string {
            $ready = isset(Systems::all()[$system]) ? $system : null;
            if ($worldId === 0) {
                $worldId = $this->addWorld($worldName, (int) $u['id'], $ready);
                $this->askAboutTables($worldId);
            }
            $system = $system === 'none' ? null : $ready ?? $db->value('SELECT game_system FROM {worlds} WHERE id = ?', [$worldId]);
            $slug = $this->slug('campaigns', $name);
            $id = $db->insert('INSERT INTO {campaigns} (world_id, slug, name, summary, game_system, created_at) VALUES (?,?,?,?,?,UTC_TIMESTAMP())', [$worldId, $slug, $name, mb_substr(trim(App::post('summary')), 0, 1000), $system]);
            $db->run('INSERT INTO {members} (campaign_id, user_id, role) VALUES (?,?,?)', [$id, $u['id'], 'gm']);
            return $slug;
        });
        throw new Redirect("/c/$slug");
    }

    public function home(string $slug): void
    {
        $c = $this->campaign($slug);
        $counts = array_fill_keys(array_keys(Types::ALL), 0);
        $recent = $this->app->notes->visible($c, $c['viewer'], null, 'recent');
        foreach ($recent as $n) {
            $counts[$n['type']]++;
        }
        $now = $this->app->date->get($c, $c['viewer']);
        $events = [];
        if ($now !== null && $now['date'] !== null) {
            $today = $now['calendar']->number($now['date']);
            $events = CampaignDate::between($this->app->date->dated($c, $c['viewer'], $now['note']['uid']), $today, $today);
        }
        $askTables = $c['can_edit'] && !$c['is_library'] && $this->app->db->value('SELECT ask_tables FROM {worlds} WHERE id = ?', [$c['world_id']]);
        $this->app->render('campaign', ['askTables' => $askTables, 'news' => $c['is_world'] ? null : (new NewsController($this->app))->news($c), 'campaigns' => $c['is_world'] ? $this->campaignsIn($c) : [], 'title' => $c['name'], 'ctx' => $c, 'now' => $now, 'events' => $events, 'counts' => $counts, 'recent' => array_slice($recent, 0, 12)]);
    }

    public function settings(string $slug): void
    {
        $c = $this->campaignAsGm($slug);
        $invite = $_SESSION['new_invite'] ?? null;
        unset($_SESSION['new_invite']);
        $this->app->render('settings', ['systems' => $this->app->fields->sets($c), 'title' => 'Members and settings', 'ctx' => $c, 'invite' => $invite, 'waiting' => $this->app->offers->of((int) $c['id']),
            'openInvites' => (int) $this->app->db->value('SELECT COUNT(*) FROM {invites} WHERE campaign_id = ? AND expires_at > UTC_TIMESTAMP()', [$c['id']])]);
    }

    public function updateSettings(string $slug): void
    {
        $c = $this->campaignAsOwner($slug);
        $name = trim(App::post('name'));
        if (!self::validName($name)) {
            throw new HttpError(422, 'Campaign names need 1 to 120 characters.');
        }
        $this->app->db->run('UPDATE {campaigns} SET name = ?, summary = ?, game_system = ? WHERE id = ?', [$name, mb_substr(trim(App::post('summary')), 0, 1000), $this->gameSystem($c), $c['id']]);
        App::flash('Settings saved.');
        throw new Redirect("/$slug/settings");
    }

    /** Puts a finished campaign away on everyone's front page, or brings it back. Nothing else in it changes. */
    public function archive(string $slug): void
    {
        $c = $this->campaignAsOwner($slug);
        $away = App::post('archive') === '1';
        $this->app->db->run('UPDATE {campaigns} SET archived_at = ' . ($away ? 'UTC_TIMESTAMP()' : 'NULL') . ' WHERE id = ?', [$c['id']]);
        App::flash($away ? 'The campaign is archived. Everyone in it finds it under Archived campaigns on the front page.' : 'The campaign is back among the others.');
        throw new Redirect("/$slug/settings");
    }

    public function updateMember(string $slug, string $userId): void
    {
        $c = $this->campaignAsOwner($slug);
        $db = $this->app->db;
        $role = App::post('role');
        $member = array_column($c['members'], null, 'id')[$userId] ?? throw App::notFound();
        $gms = count(array_filter($c['members'], fn ($m) => $m['role'] === 'gm'));
        if ($member['role'] === 'gm' && $role !== 'gm' && $gms === 1) {
            App::flash('A campaign needs at least one game master. Promote someone else first.');
        } elseif ($role === 'remove') {
            $db->transaction(function () use ($db, $c, $userId): void {
                $db->run('DELETE FROM {members} WHERE campaign_id = ? AND user_id = ?', [$c['id'], $userId]);
                $db->run('DELETE FROM {reveals} WHERE campaign_id = ? AND user_id = ?', [$c['id'], $userId]);
            });
            App::flash("Removed {$member['username']} from the campaign.");
        } elseif (isset(self::ROLES[$role])) {
            $db->run('UPDATE {members} SET role = ? WHERE campaign_id = ? AND user_id = ?', [$role, $c['id'], $userId]);
            App::flash("{$member['username']} now has the role " . mb_strtolower(self::ROLES[$role]) . '.');
        }
        throw new Redirect("/$slug/settings");
    }

    public function createInvite(string $slug): void
    {
        $c = $this->campaignAsOwner($slug);
        if (App::post('action') === 'withdraw') {
            $this->app->db->run('DELETE FROM {invites} WHERE campaign_id = ?', [$c['id']]);
            App::flash('All invite links for this campaign have stopped working.');
            throw new Redirect("/$slug/settings");
        }
        $role = App::post('role');
        if (!in_array($role, ['cogm', 'player', 'observer'], true)) {
            throw new HttpError(422, 'Choose a role for the invite.');
        }
        $token = bin2hex(random_bytes(24));
        $this->app->db->run('INSERT INTO {invites} VALUES (?,?,?, UTC_TIMESTAMP() + INTERVAL 7 DAY)', [hash('sha256', $token), $c['id'], $role]);
        $_SESSION['new_invite'] = ['role' => $role, 'url' => (App::isHttps() ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . App::$base . "/invite/$token"];
        throw new Redirect("/$slug/settings");
    }

    /** Someone an import wants to add answers for themselves. */
    public function answerOffer(string $slug): void
    {
        $u = $this->app->auth->requireUser();
        $offer = array_find($this->app->offers->to((int) $u['id']), fn ($o) => $o['slug'] === $slug) ?? throw App::notFound();
        if (App::post('answer') === 'join') {
            $this->app->offers->accept($offer);
            throw new Redirect("/c/$slug");
        }
        $this->app->offers->remove($offer, (int) $u['id']);
        App::flash("You said no to {$offer['name']}.");
        throw new Redirect('/');
    }

    public function withdrawOffer(string $slug, string $userId): void
    {
        $c = $this->campaignAsOwner($slug);
        App::flash($this->app->offers->remove($c, (int) $userId) ? 'They are no longer asked to join.' : 'They have answered already.');
        throw new Redirect("/$slug/settings");
    }

    public function reindex(string $slug): void
    {
        $c = $this->campaignAsGm($slug);
        $r = $this->app->notes->reindex($c);
        if (!$c['is_world']) {
            $this->app->journal->reindex($c);
        }
        // Do not name another campaign's files to this campaign's game masters.
        $r['warnings'] = array_filter($r['warnings'], fn ($w) => !str_starts_with($w, 'campaigns/') || (!$c['is_world'] && str_starts_with($w, "campaigns/{$c['slug']}/")));
        App::flash("Read {$r['count']} notes from disk, and all pictures." . ($r['warnings'] ? "\n" . implode("\n", $r['warnings']) : ''));
        throw new Redirect("/$slug/settings");
    }

    public function viewAs(string $slug): void
    {
        $c = $this->campaignAsGm($slug);
        $as = App::post('as');
        if ($as === '') {
            unset($_SESSION['view_as'][$c['id']]);
        } else {
            $_SESSION['view_as'][$c['id']] = (int) $as;
        }
        $back = App::post('back');
        throw new Redirect(preg_match('#^/' . $slug . '(/rules/[a-z0-9-]+)?/note/[a-z0-9]{12}$#D', $back) ? $back : "/$slug");
    }
}
