<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\{HttpError, Redirect};
use DjevelLama\Notes\{CampaignDate, Types};

final class CampaignController extends Controller
{
    public function dashboard(): void
    {
        if (App::query('login') === 'done' && !$this->app->auth->user()) {
            throw new Redirect('/login?cookies=off');
        }
        $u = $this->app->auth->requireUser();
        $campaigns = $this->app->db->all('SELECT c.*, w.name AS world_name, m.role FROM {campaigns} c JOIN {worlds} w ON w.id = c.world_id
            JOIN {members} m ON m.campaign_id = c.id WHERE m.user_id = ? ORDER BY c.name', [$u['id']]);
        $this->app->render('dashboard', ['title' => 'Your campaigns', 'campaigns' => $campaigns, 'askForEmail' => $u['email'] === null && $this->app->mail->isOn()]);
    }

    public function createForm(string $error = ''): void
    {
        $u = $this->app->auth->requireUser();
        $this->app->render('campaign_new', ['title' => 'New campaign', 'error' => $error,
            'worlds' => $this->app->db->all("SELECT w.id, w.name, GROUP_CONCAT(c.name ORDER BY c.name SEPARATOR ', ') AS campaigns
                FROM {worlds} w LEFT JOIN {campaigns} c ON c.world_id = w.id WHERE w.owner_id = ? GROUP BY w.id, w.name ORDER BY w.name", [$u['id']])]);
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
        if ($worldId !== 0 && !$db->value('SELECT 1 FROM {worlds} WHERE id = ? AND owner_id = ?', [$worldId, $u['id']])) {
            throw App::notFound();
        }
        $slug = $db->transaction(function () use ($db, $u, $name, $worldName, $worldId): string {
            if ($worldId === 0) {
                $worldId = $db->insert('INSERT INTO {worlds} (slug, name, owner_id, created_at) VALUES (?,?,?,UTC_TIMESTAMP())', [$this->slug('worlds', $worldName), $worldName, $u['id']]);
            }
            $slug = $this->slug('campaigns', $name);
            $id = $db->insert('INSERT INTO {campaigns} (world_id, slug, name, summary, created_at) VALUES (?,?,?,?,UTC_TIMESTAMP())', [$worldId, $slug, $name, mb_substr(trim(App::post('summary')), 0, 1000)]);
            $db->run('INSERT INTO {members} VALUES (?,?,?)', [$id, $u['id'], 'gm']);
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
        $this->app->render('campaign', ['title' => $c['name'], 'ctx' => $c, 'now' => $now, 'events' => $events, 'counts' => $counts, 'recent' => array_slice($recent, 0, 12)]);
    }

    public function settings(string $slug): void
    {
        $c = $this->campaignAsGm($slug);
        $invite = $_SESSION['new_invite'] ?? null;
        unset($_SESSION['new_invite']);
        $this->app->render('settings', ['title' => 'Members and settings', 'ctx' => $c, 'invite' => $invite,
            'openInvites' => (int) $this->app->db->value('SELECT COUNT(*) FROM {invites} WHERE campaign_id = ? AND expires_at > UTC_TIMESTAMP()', [$c['id']])]);
    }

    public function updateSettings(string $slug): void
    {
        $c = $this->campaignAsOwner($slug);
        $name = trim(App::post('name'));
        if (!self::validName($name)) {
            throw new HttpError(422, 'Campaign names need 1 to 120 characters.');
        }
        $this->app->db->run('UPDATE {campaigns} SET name = ?, summary = ? WHERE id = ?', [$name, mb_substr(trim(App::post('summary')), 0, 1000), $c['id']]);
        App::flash('Settings saved.');
        throw new Redirect("/c/$slug/settings");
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
        throw new Redirect("/c/$slug/settings");
    }

    public function createInvite(string $slug): void
    {
        $c = $this->campaignAsOwner($slug);
        if (App::post('action') === 'withdraw') {
            $this->app->db->run('DELETE FROM {invites} WHERE campaign_id = ?', [$c['id']]);
            App::flash('All invite links for this campaign have stopped working.');
            throw new Redirect("/c/$slug/settings");
        }
        $role = App::post('role');
        if (!in_array($role, ['cogm', 'player', 'observer'], true)) {
            throw new HttpError(422, 'Choose a role for the invite.');
        }
        $token = bin2hex(random_bytes(24));
        $this->app->db->run('INSERT INTO {invites} VALUES (?,?,?, UTC_TIMESTAMP() + INTERVAL 7 DAY)', [hash('sha256', $token), $c['id'], $role]);
        $_SESSION['new_invite'] = ['role' => $role, 'url' => (App::isHttps() ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . App::$base . "/invite/$token"];
        throw new Redirect("/c/$slug/settings");
    }

    public function reindex(string $slug): void
    {
        $c = $this->campaignAsGm($slug);
        $r = $this->app->notes->reindex($c);
        // Do not name another campaign's files to this campaign's game masters.
        $r['warnings'] = array_filter($r['warnings'], fn ($w) => !str_starts_with($w, 'campaigns/') || str_starts_with($w, "campaigns/$slug/"));
        App::flash("Read {$r['count']} notes from disk, and all pictures." . ($r['warnings'] ? "\n" . implode("\n", $r['warnings']) : ''));
        throw new Redirect("/c/$slug/settings");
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
        throw new Redirect(preg_match('#^/c/' . $slug . '/note/[a-z0-9]{12}$#D', $back) ? $back : "/c/$slug");
    }

    private static function validName(string $name): bool
    {
        return $name !== '' && mb_strlen($name) <= 120;
    }

    private function slug(string $table, string $name): string
    {
        $s = strtr(mb_strtolower($name), ['æ' => 'ae', 'ø' => 'o', 'å' => 'a', 'ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'é' => 'e', 'è' => 'e', 'ß' => 'ss', "'" => '', '’' => '']);
        $s = substr(trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-'), 0, 60) ?: 'untitled';
        for ($i = 1, $try = $s; $this->app->db->value("SELECT 1 FROM {{$table}} WHERE slug = ?", [$try]); $try = $s . '-' . ++$i);
        return $try;
    }
}
