<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\Redirect;
use DjevelLama\Notes\{Fields, Fight, NoteException, WikiLinks};

/** The initiative tracker: one fight at a time in each campaign. */
final class FightController extends Controller
{
    use ShowsNotes;

    /** Where opponents have their health, and what they add to a roll for initiative, in any game system. */
    private const HEALTH = ['Hit Points', 'HP', 'Stamina', 'Health'];
    private const BONUS = ['Initiative', 'Init', 'Perception'];

    public function show(string $slug, string $error = '', array $typed = []): void
    {
        $c = $this->campaign($slug);
        [$fight, $version] = $this->load($c);
        if (!$c['viewer']->seesAll) {
            $html = $this->order($c, $fight);
            $this->app->render('fight_players', ['title' => 'Initiative', 'ctx' => $c, 'onFight' => true, 'order' => $html, 'key' => self::key($html)]);
            return;
        }
        if ($fight === null) {
            $encounters = [];
            foreach ([$c, ...$c['libraries']] as $place) {
                foreach ($this->app->notes->visible($place, $place['viewer'], 'encounter') as $n) {
                    $encounters[] = ['uid' => $n['uid'], 'title' => $n['title'] . ($place['is_library'] ? " ({$place['name']})" : '')];
                }
            }
            $this->app->render('fight_start', ['title' => 'Initiative', 'ctx' => $c, 'onFight' => true, 'encounters' => $encounters, 'error' => $error]);
            return;
        }
        $titles = $this->titles($fight);
        $urls = [];
        foreach ([$fight->from, ...$fight->rows] as $r) {
            if (isset($titles[$r['uid']]) && ($at = $this->place($c, $r)) !== null) {
                $urls[$r['uid']] = "/{$at['path']}/note/{$r['uid']}";
            }
        }
        $this->app->render('fight', ['title' => 'Initiative', 'ctx' => $c, 'onFight' => true, 'fight' => $fight, 'version' => $version, 'urls' => $urls, 'error' => $error, 'typed' => $typed]);
    }

    /** The turn order alone, for pages that ask for it again and again. */
    public function now(string $slug): void
    {
        session_write_close();
        $c = $this->campaign($slug);
        $html = $this->order($c, $this->load($c)[0]);
        if (App::query('have') === self::key($html)) {
            http_response_code(204);
            return;
        }
        header('X-Order: ' . self::key($html));
        echo $html;
    }

    public function start(string $slug): void
    {
        $c = $this->campaignToRun($slug);
        if ($this->load($c)[0] !== null) {
            App::flash('A fight is already going on. End it before you start another.');
            throw new Redirect("/$slug/fight");
        }
        $fight = new Fight();
        try {
            foreach ($c['players'] as $p) {
                $fight->add(['name' => $p['username'], 'user' => (int) $p['id'], 'see' => 'name']);
            }
            if (($uid = App::post('note')) !== '') {
                [$place, $note] = $this->encounter($c, $uid);
                $fight->from = ['uid' => $uid, 'library' => $place['is_library'] ? (int) $place['world_id'] : 0, 'title' => $note['title']];
                foreach ($this->opponents($place, $place['viewer'], $this->app->notes->read($place, $note)[0])['rows'] ?? [] as $r) {
                    $fight->add($this->combatant($c, $r['name'], $r['note']), $r['count']);
                }
            }
        } catch (NoteException $e) {
            http_response_code(422);
            $this->show($slug, $e->getMessage());
            return;
        }
        // Someone else may have started one in the meantime.
        $this->app->db->run('INSERT IGNORE INTO {fights} (campaign_id, state, updated_at) VALUES (?,?,UTC_TIMESTAMP())', [$c['id'], $fight->toJson()]);
        throw new Redirect("/$slug/fight");
    }

    public function change(string $slug): void
    {
        $c = $this->campaignToRun($slug);
        [$fight, $version] = $this->load($c);
        if ($fight === null) {
            App::flash('The fight has ended.');
            throw new Redirect("/$slug/fight");
        }
        $action = App::post('action');
        if ($action === 'end') {
            $this->app->db->run('DELETE FROM {fights} WHERE campaign_id = ?', [$c['id']]);
            App::flash('The fight has ended.');
            throw new Redirect($fight->from['uid'] !== '' && ($at = $this->place($c, $fight->from)) && isset($this->titles($fight)[$fight->from['uid']]) ? "/{$at['path']}/note/{$fight->from['uid']}" : "/$slug");
        }
        $typed = is_array($_POST['row'] ?? null) ? $_POST['row'] : [];
        try {
            if (App::post('version') !== (string) $version) {
                throw new NoteException('The fight was changed somewhere else since you opened this page, so nothing was saved. This is how it is now.');
            }
            $fight->write($typed);
            $this->addFromForm($c, $fight);
            [$do, $id] = explode(':', $action, 2) + [1 => ''];
            match ($do) {
                'begin' => $fight->begin(),
                'next' => $fight->step(1),
                'previous' => $fight->step(-1),
                'sort' => $fight->sort(),
                'roll' => $fight->roll(),
                'up' => $fight->move($id, -1),
                'down' => $fight->move($id, 1),
                default => null,
            };
            if (!$this->app->db->run('UPDATE {fights} SET version = version + 1, round = ?, state = ?, updated_at = UTC_TIMESTAMP() WHERE campaign_id = ? AND version = ?', [$fight->round, $fight->toJson(), $c['id'], $version])->rowCount()) {
                throw new NoteException('The fight was changed somewhere else at the same moment, so nothing was saved. This is how it is now.');
            }
        } catch (NoteException $e) {
            http_response_code(422);
            $this->show($slug, $e->getMessage(), App::post('version') === (string) $version ? $typed : []);
            return;
        }
        throw new Redirect("/$slug/fight" . ($fight->round && in_array($do, ['next', 'previous', 'begin'], true) ? '#now' : ''));
    }

    private function addFromForm(array $c, Fight $fight): void
    {
        $name = trim(App::post('add'));
        if ($name === '') {
            return;
        }
        $count = filter_var(App::post('add_count') ?: '1', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if ($count === false || !mb_check_encoding($name, 'UTF-8') || mb_strlen($name) > 150) {
            throw new NoteException('Write a name of up to 150 letters, and how many as a number from 1 to 100.');
        }
        $fight->add($this->combatant($c, $name, $this->finder($c, $c['viewer'])(WikiLinks::key($name))), $count);
    }

    /** @param ?array $note from finder() @return array a row for Fight::add() */
    private function combatant(array $c, string $name, ?array $note): array
    {
        if ($note === null) {
            return ['name' => $name];
        }
        $place = $note['place'] ?? $c;
        $numbers = $this->app->notes->numbers([$note['uid']])[$note['uid']] ?? [];
        $first = function (array $fields) use ($place, $note, $numbers): ?float {
            foreach ($this->app->fields->used($place) as $system) {
                foreach ($fields as $f) {
                    if (($n = $numbers[Fields::fieldKey($system, $note['type'], $f)] ?? null) !== null) {
                        return $n;
                    }
                }
            }
            return null;
        };
        $health = $first(self::HEALTH);
        $health = $health === null ? null : max(0, min(999999, (int) $health));
        return ['name' => $note['title'], 'title' => $note['title'], 'uid' => $note['uid'], 'library' => $place['is_library'] ? (int) $place['world_id'] : 0,
            'health' => $health, 'max' => $health, 'bonus' => max(-99.0, min(99.0, $first(self::BONUS) ?? 0.0))];
    }

    /** What the viewer may see of the fight, as HTML. */
    private function order(array $c, ?Fight $fight): string
    {
        $titles = $fight ? $this->titles($fight) : [];
        $order = $fight?->order(fn (array $r): ?string => isset($titles[$r['uid']]) && ($this->place($c, $r)['viewer'] ?? null)?->canSee($r['uid']) ? $titles[$r['uid']] : null);
        return $order === null ? '' : $this->app->part('fight_order', ['order' => $order, 'me' => $c['view_as_id'] ?? (int) $this->app->auth->user()['id'],
            'link' => fn (array $r): string => "/{$this->place($c, $r)['path']}/note/{$r['uid']}"]);
    }

    /** The campaign or the library that a row's note is in, or null when the campaign no longer uses the library. */
    private function place(array $c, array $row): ?array
    {
        return $row['library'] ? array_find($c['libraries'], fn ($l) => (int) $l['world_id'] === $row['library']) : $c;
    }

    /** The titles the notes have now. @return array<string,string> */
    private function titles(Fight $fight): array
    {
        $uids = array_values(array_unique(array_filter([$fight->from['uid'], ...array_column($fight->rows, 'uid')], 'strlen')));
        return $uids ? array_column($this->app->db->all('SELECT uid, title FROM {notes} WHERE uid IN (' . implode(',', array_fill(0, count($uids), '?')) . ')', $uids), 'title', 'uid') : [];
    }

    /** @return array{array,array} the campaign or library it is in, and its row */
    private function encounter(array $c, string $uid): array
    {
        foreach ([$c, ...$c['libraries']] as $place) {
            $note = array_find($this->app->notes->visible($place, $place['viewer'], 'encounter'), fn ($n) => $n['uid'] === $uid);
            if ($note !== null) {
                return [$place['is_library'] ? ['campaign' => $c] + $place : $place, $note];
            }
        }
        throw App::notFound();
    }

    /** @return array{?Fight,int} */
    private function load(array $c): array
    {
        $row = $this->app->db->one('SELECT version, state FROM {fights} WHERE campaign_id = ?', [$c['id']]);
        return $row ? [Fight::fromJson($row['state']), (int) $row['version']] : [null, 0];
    }

    private function campaignToRun(string $slug): array
    {
        $c = $this->campaign($slug);
        return $c['can_edit'] ? $c : throw App::notFound();
    }

    private static function key(string $html): string
    {
        return substr(sha1($html), 0, 12);
    }
}
