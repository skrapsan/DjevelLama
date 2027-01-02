<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\Redirect;
use DjevelLama\Notes\{Document, Encounter, Fields, NoteException, WikiLinks};
use DjevelLama\Tables\{Defaults, Mix, Roller, TableStore};

/** The randomizer: NPCs, encounters and a world's own tables. Only for game masters and those who edit the world. */
final class TableController extends Controller
{
    use ShowsNotes;

    private const SPARE = 2;
    /** Where the fields of an opponent, in any game system, tell how strong it is and what kind it is. */
    private const LEVEL = ['level', 'challenge rating', 'cr', 'lv'];
    private const KIND = ['organization'];

    public function index(string $slug): void
    {
        $c = $this->source($slug);
        $this->show('tables', $c, ['title' => 'Randomizer', 'tables' => $this->app->tables->all($c), 'ancestries' => $this->app->tables->ancestries($c, $this->system($c))]);
    }

    /** The answer to the question a new world asks. */
    public function answer(string $slug): void
    {
        $c = $this->source($slug);
        $this->app->db->run('UPDATE {worlds} SET ask_tables = 0 WHERE id = ?', [$c['world_id']]);
        if (App::post('answer') === 'change') {
            throw new Redirect("/$slug/tables#lists");
        }
        App::flash('The world uses the ready-made lists. You find them under Randomizer.');
        throw new Redirect("/$slug");
    }

    // ---- NPCs ----------------------------------------------------------

    public function npc(string $slug): void
    {
        $c = $this->source($slug);
        $with = $this->playersFrom($c, App::query('with'));
        $this->showNpc($c, $with, $this->rollNpc($c, $with, Defaults::NPC, []));
    }

    public function changeNpc(string $slug): void
    {
        $c = $this->source($slug);
        $with = $this->playersFrom($c, App::post('with'));
        $npc = self::posted(Defaults::NPC);
        if (App::post('action') !== 'save') {
            $again = App::post('roll');
            $this->showNpc($c, $with, $this->rollNpc($c, $with, match (true) {
                in_array($again, ['ancestry', 'gender'], true) => [$again, 'name'], // the name has to suit them
                in_array($again, Defaults::NPC, true) => [$again],
                default => $again === 'all' ? Defaults::NPC : [],
            }, $npc));
            return;
        }
        $line = fn (string $id): string => $npc[$id] === '' ? '' : '**' . Defaults::label($id) . ":** {$npc[$id]}\n\n";
        $secret = fn (string $title, array $ids): string => ($in = implode('', array_map($line, $ids))) === '' ? '' : "\n:::secret $title\n$in:::\n";
        try {
            $uid = $this->app->notes->save($c, null, ['type' => 'opponent', 'title' => $npc['name'], 'scope' => 'campaign', 'parent' => '', 'aliases' => [], 'tags' => ['npc'], 'image' => '',
                'properties' => array_filter(['Ancestry' => $npc['ancestry'], 'Gender' => $npc['gender'], 'Age' => $npc['age'], 'Profession' => $npc['profession']], 'strlen'),
                // In parts, so that each can be revealed when the players find it out.
                'body' => ltrim(rtrim($line('physical')) . "\n" . $secret('Manner', ['attitude', 'personality', 'interest', 'patience']) . $secret('Background', ['background', 'relationship'])
                    . $secret('What they want', ['motivation', 'goal']) . $secret('For the game master', ['alignment', 'challenge', 'romance']))]);
        } catch (NoteException $e) {
            http_response_code(422);
            $this->showNpc($c, $with, $npc, $e->getMessage());
            return;
        }
        App::flash("Saved {$npc['name']}. Players see nothing until you reveal it.");
        throw new Redirect("/$slug/note/$uid");
    }

    /** @param list<string> $ids what to roll; the rest stays as it is */
    private function rollNpc(array $c, ?array $with, array $ids, array $npc): array
    {
        $roller = $this->roller($c, $with);
        foreach ($ids as $id) {
            $npc[$id] = match ($id) { 'name' => '', 'ancestry' => $roller->ancestry(), default => $roller->on($id) };
        }
        if (in_array('name', $ids, true)) {
            $npc['name'] = $roller->name($npc['ancestry'], $npc['gender']);
        }
        return $npc;
    }

    private function showNpc(array $c, ?array $with, array $npc, string $error = ''): void
    {
        $this->show('random_npc', $c, ['title' => 'Random NPC', 'npc' => $npc, 'with' => $with['slug'] ?? '', 'error' => $error, 'tables' => $this->app->tables->all($c),
            'campaigns' => $c['is_world'] ? $this->run($c) : []]);
    }

    /** The campaign whose players an NPC can know. In a world one is chosen, among those the person runs. */
    private function playersFrom(array $c, string $slug): ?array
    {
        return $c['is_world'] ? array_find($this->run($c), fn ($x) => $x['slug'] === $slug) : $c;
    }

    /** @return list<array> */
    private function run(array $c): array
    {
        return array_values(array_filter($this->campaignsIn($c), fn ($x) => in_array($x['role'], ['gm', 'cogm'], true)));
    }

    // ---- Encounters ----------------------------------------------------

    public function encounter(string $slug): void
    {
        $c = $this->source($slug);
        $players = count($this->players($c));
        $this->showEncounter($c, $this->rollEncounter($c, ['players' => (string) ($players ?: 4), 'tag' => '', 'from' => '', 'to' => '', 'title' => ''], 'all'));
    }

    public function changeEncounter(string $slug): void
    {
        $c = $this->source($slug);
        $in = self::posted(['players', 'tag', 'from', 'to', 'title', 'encounter-goal', 'mix', 'blockers', 'elevation', 'terrain']);
        $in['players'] = (string) max(1, min(20, (int) $in['players']));
        $list = fn (string $k): array => array_values(array_map(fn ($x) => is_string($x) ? mb_scrub(trim($x)) : '', array_slice(is_array($_POST[$k] ?? null) ? $_POST[$k] : [], 0, 30)));
        [$kinds, $counts] = [$list('kind'), $list('foe_count')];
        $in['foes'] = [];
        foreach ($list('foe') as $i => $name) {
            $kind = isset(Mix::KINDS[$kinds[$i] ?? '']) ? $kinds[$i] : 'standard';
            $in['foes'][] = ['kind' => $kind, 'count' => $counts[$i] ?? '1', 'name' => $name];
        }
        if (App::post('action') !== 'save') {
            $this->showEncounter($c, $this->rollEncounter($c, $in, App::post('roll')));
            return;
        }
        try {
            $foes = array_values(array_filter($in['foes'], fn ($f) => $f['name'] !== ''));
            $left = array_filter($in['foes'], fn ($f) => $f['name'] === '' && $f['count'] !== '');
            $mix = trim(explode('=', $in['mix'])[0]);
            $item = fn (string $id): string => $in[$id] === '' ? '' : '- ' . Defaults::label($id) . ": {$in[$id]}\n";
            $uid = $this->app->notes->save($c, null, ['type' => 'encounter', 'title' => $title = $this->freeTitle($c, $in['title'] !== '' ? $in['title'] : $in['encounter-goal'], $in['title'] === ''), 'scope' => 'campaign', 'parent' => '', 'aliases' => [], 'tags' => ['random'],
                'image' => '', 'properties' => [], 'opponents' => Encounter::check(array_map(fn ($f) => ['note' => $f['name'], 'count' => $f['count']], $foes)),
                'body' => "## Goal\n\n{$in['encounter-goal']}\n\n## Terrain\n\n" . $item('blockers') . $item('elevation') . $item('terrain') . "\n## Opponents\n\n"
                    . ($mix === '' ? '' : "$mix, ") . "for {$in['players']} " . ($in['players'] === '1' ? 'player' : 'players') . ".\n"
                    . ($left ? "\nStill to choose: " . implode(', ', array_map(fn ($f) => (int) $f['count'] . ' ' . $f['kind'], $left)) . ".\n" : '')]);
        } catch (NoteException $e) {
            http_response_code(422);
            $this->showEncounter($c, $in, $e->getMessage());
            return;
        }
        App::flash("Saved “{$title}”. Players see nothing until you reveal it, and never its opponents.");
        throw new Redirect("/$slug/note/$uid");
    }

    /** @param string $what a field, 'foes' for all monsters, 'foe-' and a number for one of them, or 'all' */
    private function rollEncounter(array $c, array $in, string $what): array
    {
        $roller = $this->roller($c, $c['is_world'] ? null : $c);
        foreach (['encounter-goal', 'mix', 'blockers', 'elevation', 'terrain'] as $id) {
            if ($what === $id || $what === 'all') {
                $in[$id] = $roller->on($id);
            }
        }
        $in['foes'] ??= [];
        $pool = $this->pool($c, $in);
        $taken = array_column($in['foes'], 'name');
        $choose = function (string $kind) use ($pool, $roller, &$taken): string {
            $names = array_column(array_filter($pool, fn ($o) => $o['kind'] === $kind), 'title');
            $names = array_values(array_diff($names, $taken)) ?: $names;
            return $names ? $taken[] = $roller->one($names) : '';
        };
        if (in_array($what, ['all', 'mix', 'foes'], true)) {
            $taken = [];
            try {
                $in['foes'] = array_map(fn ($p) => ['kind' => $p['kind'], 'count' => (string) $p['count'], 'name' => $choose($p['kind'])], Mix::read($in['mix'], (int) $in['players'])['parts']);
            } catch (NoteException $e) {
                $in['problem'] = $e->getMessage();
            }
        } elseif (preg_match('/^foe-(\d{1,2})$/D', $what, $m) && isset($in['foes'][(int) $m[1]])) {
            $in['foes'][(int) $m[1]]['name'] = $choose($in['foes'][(int) $m[1]]['kind']);
        }
        return $in;
    }

    private function showEncounter(array $c, array $in, string $error = ''): void
    {
        $find = $this->finder($c, $c['viewer']);
        $resolver = $this->resolver($c, $c['viewer']);
        $blocks = [];
        foreach ($in['foes'] as $f) {
            $hit = $f['name'] === '' ? null : $find(WikiLinks::key($f['name']));
            if ($hit === null || isset($blocks[$hit['uid']])) {
                continue;
            }
            $place = $hit['place'] ?? $c;
            try {
                $doc = $this->app->notes->read($place, $this->app->notes->find($place, $hit['uid']))[0];
            } catch (NoteException) {
                continue; // its own page explains what is wrong
            }
            $s = $this->stats($place, $place['viewer'], $hit, $doc, $resolver, []);
            $groups = [];
            foreach ([$s['open'], $s['hidden']] as $part) {
                foreach ($part as $system => $of) {
                    $groups[$system] = [...$groups[$system] ?? [], ...$of];
                }
            }
            $blocks[$hit['uid']] = ['title' => $hit['title'], 'url' => note_path($c, $hit), 'systems' => $groups];
        }
        $pool = $this->pool($c, ['tag' => '', 'from' => '', 'to' => '']);
        $this->show('random_encounter', $c, ['title' => 'Random encounter', 'in' => $in, 'error' => $error ?: $in['problem'] ?? '', 'blocks' => $blocks, 'pool' => $pool, 'fits' => count($this->pool($c, $in)),
            'tags' => array_values(array_unique(array_merge([], ...array_column($pool, 'tags'))))]);
    }

    /**
     * The opponents to choose from, in the campaign, its world and its libraries. A tag or the field Organization tells the kind.
     * Others count as standard if they have statistics, and the rest are people, not monsters.
     *
     * @return list<array{title:string,kind:string,tags:list<string>}>
     */
    private function pool(array $c, array $in): array
    {
        $number = fn (string $s): ?float => $s === '' ? null : Fields::number($s);
        [$from, $to, $tag] = [$number($in['from']), $number($in['to']), Roller::key($in['tag'])];
        $out = [];
        foreach ([$c, ...$c['libraries']] as $place) {
            $notes = $this->app->notes->visible($place, $place['viewer'], 'opponent');
            $tags = $this->app->notes->tags($place, $notes);
            $stats = $this->app->notes->stats($place, $place['viewer'], 'opponent');
            [$levels, $kinds] = [$this->fieldKeys($place, self::LEVEL), $this->fieldKeys($place, self::KIND)];
            foreach ($notes as $n) {
                $mine = array_map(Roller::key(...), $tags[$n['uid']] ?? []);
                $has = $stats[$n['uid']] ?? [];
                $first = fn (array $keys): ?array => ($k = array_find($keys, fn ($k) => isset($has[$k]))) === null ? null : $has[$k];
                $kind = $this->kind([...$mine, ...preg_split('/[^a-z]+/', Roller::key($first($kinds)['value'] ?? '')) ?: []]) ?? ($has && !in_array('npc', $mine, true) ? 'standard' : null);
                $level = $first($levels)['number'] ?? null;
                if ($kind === null || ($tag !== '' && !in_array($tag, $mine, true)) || (($from !== null || $to !== null) && $level === null) || ($from !== null && $level < $from) || ($to !== null && $level > $to)) {
                    continue;
                }
                $out[WikiLinks::key($n['title'])] ??= ['title' => $n['title'], 'kind' => $kind, 'tags' => $tags[$n['uid']] ?? []];
            }
        }
        return array_values($out);
    }

    /** @param list<string> $words */
    private function kind(array $words): ?string
    {
        foreach (['solo' => ['solo'], 'elite' => ['elite', 'leader'], 'minion' => ['minion', 'mook', 'minions', 'mooks'], 'standard' => ['standard', 'horde', 'platoon']] as $kind => $any) {
            if (array_intersect($any, $words)) {
                return $kind;
            }
        }
        return null;
    }

    /** @return list<string> how the index knows the fields with one of these names */
    private function fieldKeys(array $place, array $names): array
    {
        $out = [];
        foreach ($this->app->fields->used($place) as $id) {
            foreach (Fields::fieldsOf($this->app->fields->sets($place)[$id], 'opponent') as $field) {
                if (in_array(Fields::key($field), $names, true)) {
                    $out[] = Fields::fieldKey($id, 'opponent', $field);
                }
            }
        }
        return $out;
    }

    /** The title, with a number after it if that is needed for links to work and nobody has chosen it. */
    private function freeTitle(array $c, string $title, bool $mayChange): string
    {
        $title = $title === '' ? 'Random encounter' : $title;
        $taken = $this->app->notes->names($c);
        for ($try = $title, $i = 2; $mayChange && isset($taken[WikiLinks::key($try)]); $i++) {
            $try = "$title $i";
        }
        return $try;
    }

    // ---- The tables ----------------------------------------------------

    public function roll(string $slug, string $id): void
    {
        $c = $this->source($slug);
        $t = $this->app->tables->all($c)[$id] ?? throw App::notFound();
        $times = max(1, min(20, (int) (App::query('times') ?: 1)));
        $roller = $this->roller($c, $c['is_world'] ? null : $c);
        $resolver = $this->resolver($c, $c['viewer']);
        $this->show('table_roll', $c, ['title' => $t['name'], 'id' => $id, 'table' => $t, 'times' => $times, 'results' => array_map(fn () => $this->value($roller->on($id), $resolver), range(1, $times))]);
    }

    public function form(string $slug, string $id = ''): void
    {
        $c = $this->source($slug);
        $t = $id === '' ? ['name' => mb_substr(App::query('name'), 0, 60), 'entries' => [], 'hash' => '', 'own' => true, 'changed' => false, 'error' => ''] : $this->app->tables->all($c)[$id] ?? throw App::notFound();
        $this->edit($c, $id, ['lines' => implode("\n", $t['entries'])] + $t, $t['error'] === '' ? '' : "The file for this table cannot be read, so the ready-made lines are used, if there are any. {$t['error']}");
    }

    public function save(string $slug, string $id = ''): void
    {
        $c = $this->source($slug);
        $t = $id === '' ? ['own' => true, 'changed' => false] : $this->app->tables->all($c)[$id] ?? throw App::notFound();
        $delete = $id !== '' && App::post('action') === 'delete' && ($t['own'] || $t['changed']);
        try {
            if ($id === '') {
                $id = $this->app->tables->create($c, App::post('name'), App::post('lines'));
            } elseif ($delete) {
                $this->app->tables->delete($c, $id, App::post('hash'));
            } else {
                $this->app->tables->save($c, $id, App::post('name'), App::post('lines'), App::post('hash'));
            }
        } catch (NoteException $e) {
            http_response_code(422);
            $this->edit($c, $id, ['name' => $t['own'] ? App::post('name') : $t['name'], 'lines' => App::post('lines'), 'hash' => App::post('hash')] + $t, $e->getMessage());
            return;
        }
        App::flash($delete ? ($t['own'] ? 'The table is deleted.' : 'The ready-made list is back.') : 'Saved.');
        throw new Redirect("/$slug/tables" . ($t['own'] && !$delete ? "/roll/$id" : '#lists'));
    }

    private function edit(array $c, string $id, array $t, string $error): void
    {
        $this->show('table_form', $c, ['title' => $id === '' ? 'New table' : "Change {$t['name']}", 'id' => $id, 'table' => $t, 'error' => $error]);
    }

    public function ancestries(string $slug): void
    {
        $c = $this->source($slug);
        $a = $this->app->tables->ancestries($c, $this->system($c));
        $text = fn (array $x): array => array_map(fn ($v) => is_array($v) ? implode(', ', $v) : (string) $v, $x);
        $this->editAncestries($c, array_map($text, $a['list']), $a, $a['error'] === '' ? '' : "The file cannot be read, so the ready-made ancestries are used. {$a['error']}");
    }

    public function saveAncestries(string $slug): void
    {
        $c = $this->source($slug);
        $reset = App::post('action') === 'reset';
        $rows = [];
        foreach (array_slice(is_array($_POST['a'] ?? null) ? $_POST['a'] : [], 0, 100) as $r) {
            $rows[] = array_map(fn ($k) => is_array($r) && is_string($r[$k] ?? null) ? mb_scrub($r[$k]) : '', ['name' => 'name', 'weight' => 'weight', 'female' => 'female', 'male' => 'male', 'any' => 'any', 'family' => 'family']);
        }
        try {
            $this->app->tables->saveAncestries($c, $reset ? null : $rows, App::post('hash'));
        } catch (NoteException $e) {
            http_response_code(422);
            $this->editAncestries($c, array_values(array_filter($rows, fn ($r) => $r['name'] . $r['female'] . $r['male'] . $r['any'] . $r['family'] !== '')), ['hash' => App::post('hash'), 'changed' => false], $e->getMessage());
            return;
        }
        App::flash($reset ? 'The ready-made ancestries are back.' : 'Ancestries saved.');
        throw new Redirect("/$slug/tables#lists");
    }

    private function editAncestries(array $c, array $rows, array $about, string $error): void
    {
        $spare = ['name' => '', 'weight' => '1', 'female' => '', 'male' => '', 'any' => '', 'family' => ''];
        $this->show('ancestries', $c, ['title' => 'Ancestries and names', 'rows' => [...$rows, ...array_fill(0, self::SPARE, $spare)], 'about' => $about, 'error' => $error]);
    }

    // --------------------------------------------------------------------

    private function show(string $template, array $c, array $vars): void
    {
        $this->app->render($template, $vars + ['ctx' => $c, 'onTables' => true]);
    }

    private function source(string $slug): array
    {
        $c = $this->campaignAsGm($slug);
        return $c['can_edit'] && !$c['is_library'] ? $c : throw App::notFound();
    }

    /** That of the world, also when the campaign has chosen another, since all its campaigns share the lists. */
    private function system(array $c): ?string
    {
        return $this->app->db->value('SELECT game_system FROM {worlds} WHERE id = ?', [$c['world_id']]);
    }

    private function roller(array $c, ?array $with): Roller
    {
        return new Roller($this->app->tables->all($c), $this->app->tables->ancestries($c, $this->system($c))['list'], $with === null ? [] : $this->players($with));
    }

    /** @return list<string> those who play in a campaign now */
    private function players(array $c): array
    {
        return array_column($this->app->db->all("SELECT u.username FROM {members} m JOIN {users} u ON u.id = m.user_id WHERE m.campaign_id = ? AND m.role = 'player' AND u.is_active = 1 ORDER BY u.username", [$c['id']]), 'username');
    }

    /** @param list<string> $ids @return array<string,string> one line of text for each */
    private static function posted(array $ids): array
    {
        return array_combine($ids, array_map(fn ($k) => mb_substr(trim(preg_replace('/\s+/u', ' ', mb_scrub(App::post($k))) ?? ''), 0, 1000), $ids));
    }
}
