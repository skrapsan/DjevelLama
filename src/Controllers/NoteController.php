<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\{HttpError, Redirect};
use DjevelLama\Notes\{CampaignDate, Document, Encounter, Fields, Hints, ImageStore, NoteDate, NoteException, Pins, Reveals, Secrets, Types, Viewer, WikiLinks};

final class NoteController extends Controller
{
    use ShowsNotes;

    public function index(string $slug, string $type): void
    {
        $c = $this->campaign($slug);
        if (!Types::valid($type)) {
            throw App::notFound();
        }
        $notes = $this->app->notes->visible($c, $c['viewer'], $type);
        [$notes, $list] = $this->byFields($c, $type, $notes);
        $resolver = $this->resolver($c, $c['viewer']);
        $this->app->render('notes', ['title' => Types::plural($type), 'ctx' => $c, 'type' => $type, 'list' => $list, 'show' => fn (string $x): string => $this->value($x, $resolver),
            'inLibraries' => $this->inLibraries($c, $type), 'notes' => $notes, 'status' => $this->status($c), 'looks' => array_map(Reveals::look(...), $this->audiences($c))]);
    }

    public function search(string $slug): void
    {
        $c = $this->campaign($slug);
        $q = mb_substr(App::query('q'), 0, 200);
        $this->app->render('search', ['title' => 'Search', 'ctx' => $c, 'q' => $q, 'journal' => $c['is_world'] ? [] : $this->app->journal->search($c, (int) $this->app->auth->user()['id'], $q), 'results' => array_merge($this->app->notes->search($c, $c['viewer'], $q),
            ...array_map(fn ($l) => array_map(fn ($n) => $n + ['at' => $l['path'], 'library' => $l['name']], $this->app->notes->search($l, $l['viewer'], $q)), $c['libraries']))]);
    }

    /** @return list<array{path:string,name:string,notes:int}> the rules libraries with notes of this type that the viewer can see */
    private function inLibraries(array $c, string $type): array
    {
        $out = array_map(fn ($l) => ['path' => "{$l['path']}/type/$type", 'name' => $l['name'], 'notes' => count($this->app->notes->visible($l, $l['viewer'], $type))], $c['libraries'] ?? []);
        return array_values(array_filter($out, fn ($l) => $l['notes'] > 0));
    }

    /** What links to an entry of a rules library from the campaign, when the link leads to this library and not to a note of the campaign's own. */
    private function linksFromCampaign(array $l, array $note): array
    {
        $c = $l['campaign'];
        $find = $this->finder($c, $c['viewer']);
        $keys = array_keys(array_filter($this->app->notes->names($l), fn ($n) => $n['uid'] === $note['uid']));
        $out = [];
        foreach ($this->app->notes->linking($c, $keys, $c['viewer']) as $n) {
            if (($find((string) $n['target_key'])['uid'] ?? null) === $note['uid']) {
                $out[$n['uid']] = $n + ['at' => $c['path']];
            }
        }
        return array_values($out);
    }

    public function show(string $slug, string $uid): void
    {
        $c = $this->campaign($slug);
        $note = $this->note($c, $uid);
        if (!$c['viewer']->canSee($uid)) {
            if (!$c['is_gm']) {
                throw App::notFound();
            }
            $this->app->render('note_hidden', ['title' => 'Hidden from them', 'ctx' => $c, 'note' => $note]);
            return;
        }
        try {
            [$doc] = $this->app->notes->read($c, $note);
        } catch (NoteException $e) {
            throw new HttpError(500, $c['is_gm'] ? $e->getMessage() : 'This note cannot be read right now. Tell your game master.');
        }
        $resolver = $this->resolver($c, $c['viewer']);
        $pictures = $this->pictures($c, $c['viewer']);
        $props = $this->properties($doc, $resolver, $pictures);
        $reveals = $c['can_reveal'] ? $this->app->reveals->of($c, $note) : ($c['can_edit'] ? null : []);
        $c['may_publish'] = Reveals::mayPublish($c, $note);
        $c['public_reach'] = ($note['campaign_id'] === null ? "Players in all campaigns of the world" : 'Everyone in this campaign') . ($c['wiki_on'] ? ', and anyone who opens the public wiki.' : '. Also anyone at all, if the public wiki is turned on.');
        $tree = $this->app->notes->tree($c, $c['viewer']);
        $backlinks = [...isset($c['campaign']) ? $this->linksFromCampaign($c, $note) : [], ...$this->app->notes->backlinks($c, $note, $c['viewer'])];
        $onMaps = $this->app->notes->onMaps($c, $note, $c['viewer'], $backlinks);
        $this->app->render('note', ['giveTo' => $c['can_edit'] && !$c['is_library'] ? $this->librariesFor($note) : [], 'campaigns' => $c['is_world'] ? array_filter($this->campaignsIn($c), fn ($x) => in_array($x['role'], ['gm', 'cogm'], true)) : [], 'hints' => $c['can_edit'] ? Hints::count($doc->body) + count(array_diff_key($doc->properties(), $doc->shownProperties())) : 0, 'tree' => $tree, 'title' => $note['title'], 'ctx' => $c, 'note' => $note, 'doc' => $doc, 'props' => $props, 'reveals' => $reveals ?? [],
            'stats' => $this->stats($c, $c['viewer'], $note, $doc, $resolver, $reveals ?? []),
            'map' => $note['type'] === 'map' ? $this->map($c, $c['viewer'], $uid, $doc, $reveals ?? []) : null,
            'cal' => $note['type'] === 'calendar' ? CalendarController::view($this->app, $c, $note, $doc, $c['viewer']) : null,
            'foes' => $this->opponents($c, $c['viewer'], $doc),
            'comments' => $c['is_world'] ? null : TalkController::read($this->app, $c, $this->app->talk->comments($c, $uid)),
            'when' => $this->when($c, $doc),
            'played' => $note['type'] === 'session' ? self::realDate($doc->meta['played'] ?? '') : null,
            'choices' => $note['type'] === 'map' && $c['can_edit'] ? $tree->flat() : [],
            'body' => $this->renderNodes(Secrets::parse($doc->body), $c, $c['viewer'], $uid, $resolver, $pictures, $reveals),
            'onMaps' => $onMaps, 'backlinks' => array_filter($backlinks, fn ($b) => !in_array($b['uid'], array_column($onMaps, 'uid'), true))]);
    }

    /** A note for paper, with what the viewer can see and nothing else. An encounter is followed by its opponents. */
    public function paper(string $slug, string $uid): void
    {
        $c = $this->campaign($slug);
        $note = $this->note($c, $uid);
        if (!$c['viewer']->canSee($uid)) {
            throw App::notFound();
        }
        try {
            [$doc] = $this->app->notes->read($c, $note);
            $parts = [$this->onPaper($c, $note, $doc)];
            $foes = $this->opponents($c, $c['viewer'], $doc);
            $done = [$uid => true];
            foreach ($foes['rows'] ?? [] as $r) {
                if ($r['note'] !== null && !isset($done[$r['note']['uid']])) {
                    $done[$r['note']['uid']] = true;
                    $place = $r['place'];
                    if ($place['is_library'] && !$place['is_world']) {
                        $place['campaign'] = $c['campaign'] ?? $c;
                    }
                    $foe = $this->note($place, $r['note']['uid']);
                    $parts[] = $this->onPaper($place, $foe, $this->app->notes->read($place, $foe)[0]);
                }
            }
        } catch (NoteException $e) {
            throw new HttpError(500, $c['is_gm'] ? $e->getMessage() : 'This note cannot be read right now. Tell your game master.');
        }
        $this->app->render('print', ['title' => $note['title'], 'parts' => $parts, 'foes' => $foes, 'back' => "/$slug/note/$uid", 'secrets' => $c['viewer']->seesAll && !$c['is_world']], 'print_layout');
    }

    private function onPaper(array $c, array $note, Document $doc): array
    {
        $v = $c['viewer'];
        $c = ['can_edit' => false, 'can_reveal' => false] + $c;
        $resolver = $this->resolver($c, $v);
        $pictures = $this->pictures($c, $v);
        // A picture that waits until it is scrolled to would be missing on paper.
        $now = fn (string $html): string => str_replace(' loading="lazy"', '', $html);
        return ['note' => $note, 'ctx' => $c, 'stats' => ['rest' => []] + $this->stats($c, $v, $note, $doc, $resolver, []), 'props' => array_map($now, $this->properties($doc, $resolver, $pictures)),
            'map' => $note['type'] === 'map' ? $this->map($c, $v, $note['uid'], $doc, []) : null, 'body' => $now($this->renderNodes(Secrets::parse($doc->body), $c, $v, $note['uid'], $resolver, $pictures, null))];
    }

    public function createForm(string $slug): void
    {
        $c = $this->campaignAsGm($slug);
        $type = Types::valid(App::query('type')) ? App::query('type') : 'knowledge';
        $parent = $this->app->notes->find($c, App::query('parent'));
        $gm = new Viewer($this->app->db, (int) $c['id'], true, 0);
        $first = null;
        if (preg_match('/^(-?\d{1,6})-(\d{1,2})-(\d{1,4})$/D', App::query('date'), $m) && $this->app->notes->find($c, App::query('calendar'))) {
            $day = [(int) $m[1], (int) $m[2], (int) $m[3]];
            $first = new NoteDate(App::query('calendar'), $day, $day);
        } elseif ($type === 'session' && ($now = $this->app->date->get($c, $gm)) && $now['date']) {
            $first = new NoteDate($now['note']['uid'], $now['date'], $now['date']);
        }
        $this->form($c, null, self::dateFields($first, '') + ['type' => $type, 'title' => mb_substr(App::query('title'), 0, 150), 'parent' => $parent['uid'] ?? '',
            'scope' => ($parent['campaign_id'] ?? null) !== null ? 'campaign' : Types::defaultScope($type),
            'aliases' => '', 'image' => '', 'hash' => '', 'stats' => [], 'opponents' => []] + $this->app->templates->get($c, $type));
    }

    public function create(string $slug): void
    {
        $this->store($this->campaignAsGm($slug), null);
    }

    public function editForm(string $slug, string $uid): void
    {
        $c = $this->campaignAsGm($slug);
        $note = $this->note($c, $uid);
        [$doc, $hash] = $this->app->notes->read($c, $note);
        // Not from an earlier version, since the calendar may have changed after it.
        $known = $this->app->date->calendars($c, new Viewer($this->app->db, (int) $c['id'], true, 0));
        $dates = self::dateFields($this->datedElsewhere($c, $note, $known) ? null : NoteDate::read($doc->meta), self::realDate($doc->meta['played'] ?? '')?->format('Y-m-d') ?? '');
        $notice = '';
        if (App::query('revision') !== '') {
            $doc = $this->app->notes->revision($c, $note, App::query('revision')) ?? throw App::notFound();
            $notice = 'This is the earlier version. Save it to make it current.';
        }
        $this->form($c, $note, self::toForm($doc, $note) + $dates + ['hash' => $hash], '', $notice);
    }

    public function update(string $slug, string $uid): void
    {
        $c = $this->campaignAsGm($slug);
        $this->store($c, $this->note($c, $uid));
    }

    public function delete(string $slug, string $uid): void
    {
        $c = $this->campaignAsGm($slug);
        $note = $this->note($c, $uid);
        $this->app->notes->delete($c, $note);
        App::flash("Deleted “{$note['title']}”. You can restore it from the trash.");
        throw new Redirect("/$slug/type/{$note['type']}");
    }

    public function move(string $slug, string $uid): void
    {
        $c = $this->campaignAsGm($slug);
        $note = $this->note($c, $uid);
        $where = App::post('where');
        if (!in_array($where, ['in', 'before', 'end'], true)) {
            throw new HttpError(422, 'Choose where to move the note.');
        }
        try {
            $this->app->notes->move($c, $note, App::post('parent'), $where, App::post('next'));
        } catch (NoteException $e) {
            App::flash($e->getMessage());
        }
        throw App::back();
    }

    public function reveal(string $slug, string $uid): void
    {
        $c = $this->campaignAsGm($slug);
        $note = $this->note($c, $uid);
        $key = App::post('secret');
        if (!$c['can_reveal'] && $c['is_library'] && $c['is_world']) {
            throw App::notFound();
        }
        if ($key === '' && in_array($note['type'], $c['open_types'] ?? [], true)) {
            throw new HttpError(422, 'Players can read everything of this type in the library.');
        }
        if ($key !== '' && !in_array($key, [...$this->app->notes->secretKeys($note), ...$this->app->fields->groupKeys($c, $note['type'])], true)) {
            throw App::notFound();
        }
        $allowed = [0, ...array_map(fn ($p) => (int) $p['id'], $c['players'])];
        $to = array_values(array_intersect($allowed, array_map('intval', array_filter((array) ($_POST['to'] ?? []), 'is_string'))));
        if (!$c['is_world']) {
            $this->app->reveals->set($c, $uid, $key, $to);
        }
        if (Reveals::mayPublish($c, $note)) {
            $this->app->reveals->setPublic($note, $key, App::post('public') !== '');
        }
        $now = $this->app->reveals->of($c, $note);
        $to = $now[$key] ?? [];
        $public = in_array(Reveals::EVERYONE, $to, true);
        $msg = $to ? 'Revealed to ' . self::audience($to, $c['players']) . '.' : ($c['is_world'] ? 'Not public. Campaigns it was revealed in still see it.' : 'Hidden from everyone but the game masters.');
        if ($key !== '' && $to && empty($now[''])) {
            $msg .= ' The note itself is still hidden, so reveal that too.';
        } elseif ($key !== '' && $public && !in_array(Reveals::EVERYONE, $now[''], true)) {
            $msg .= ' The note itself is not revealed to everyone yet, so do that too.';
        }
        App::flash($msg);
        throw new Redirect("/$slug/note/$uid");
    }

    public function history(string $slug, string $uid): void
    {
        $c = $this->campaignAsGm($slug);
        $note = $this->note($c, $uid);
        $this->app->render('history', ['title' => 'Earlier versions', 'ctx' => $c, 'note' => $note, 'revisions' => $this->app->notes->revisions($c, $note)]);
    }

    public function revision(string $slug, string $uid, string $rev): void
    {
        $c = $this->campaignAsGm($slug);
        $note = $this->note($c, $uid);
        $doc = $this->app->notes->revision($c, $note, $rev) ?? throw App::notFound();
        $this->app->render('revision', ['title' => $note['title'], 'ctx' => $c, 'note' => $note, 'rev' => $rev, 'source' => $doc->body]);
    }

    public function names(string $slug): void
    {
        $c = $this->campaignAsGm($slug);
        $images = $this->app->images->all($c);
        $names = array_merge(...array_map(fn ($x) => array_values($this->app->notes->names($x)), [$c, ...$c['libraries']]));
        $titles = fn (array $rows): array => array_values(array_unique(array_column($rows, 'title')));
        header('Content-Type: application/json');
        echo json_encode(['notes' => $titles($names), 'opponents' => $titles(array_filter($names, fn ($n) => $n['type'] === 'opponent')),
            'images' => array_column(array_values($images), 'name'),
            'pictures' => (object) array_map(fn ($i) => App::$base . "/{$c['path']}/image/{$i['uid']}", $images)], JSON_THROW_ON_ERROR);
    }

    public function preview(string $slug): void
    {
        $c = $this->campaignAsGm($slug);
        $gm = new Viewer($this->app->db, (int) $c['id'], true, 0);
        header('Content-Type: text/html; charset=utf-8');
        echo $this->renderNodes(Secrets::parse(App::post('body')), $c, $gm, '', $this->resolver($c, $gm), $this->pictures($c, $gm), null);
    }

    // --------------------------------------------------------------------

    private function note(array $c, string $uid): array
    {
        return $this->app->notes->find($c, $uid) ?? throw App::notFound();
    }

    private function store(array $c, ?array $note): void
    {
        $in = [];
        foreach (['type', 'title', 'scope', 'parent', 'aliases', 'tags', 'properties', 'body', 'image', 'hash', ...array_keys(self::dateFields(null, '')), 'move_today'] as $k) {
            $in[$k] = App::post($k);
        }
        $in['stats'] = Fields::fromForm($_POST['stats'] ?? []);
        $in['opponents'] = Encounter::fromForm($_POST['foe'] ?? [], $_POST['foe_count'] ?? []);
        try {
            $props = Document::readProperties($in['properties']);
            $split = fn (string $s): array => (new Document(['x' => $s], ''))->list('x');
            $uid = $this->app->notes->save($c, $note, ['aliases' => $split($in['aliases']), 'tags' => $split($in['tags']), 'properties' => $props, ...$in['type'] === 'encounter' && isset($_POST['foe']) ? ['opponents' => Encounter::check($in['opponents'])] : ['opponents' => null],
                'game_date' => $date = $this->dateFrom($c, $note, $in), 'played' => $in['type'] === 'session' ? $in['played'] : ''] + $in, $in['hash']);
        } catch (NoteException $e) {
            http_response_code(422);
            $this->form($c, $note, $in, $e->getMessage());
            return;
        }
        if ($note !== null && $note['campaign_id'] !== null && $in['scope'] !== 'campaign' && !$this->app->reveals->movedToWorld($c, $uid)) {
            App::flash('Saved. The note is not revealed to everyone any more, since only those who edit the world can decide that for its notes.');
            throw new Redirect("/{$c['path']}/note/$uid");
        }
        if (!$c['is_world'] && $in['move_today'] !== '' && $in['type'] === 'session' && $date !== null) {
            $this->app->date->moveTo($c, $date->calendar, $date->end);
            App::flash('Saved, and moved the current date.');
        } else {
            App::flash('Saved.');
        }
        throw new Redirect("/{$c['path']}/note/$uid");
    }

    private function form(array $c, ?array $note, array $in, string $error = '', string $notice = ''): void
    {
        $gm = new Viewer($this->app->db, (int) $c['id'], true, 0);
        $parents = $this->app->notes->tree($c, $gm)->flat($note['uid'] ?? '');
        if ($note !== null && $note['campaign_id'] === null) {
            $parents = array_filter($parents, fn ($p) => $p[1]['campaign_id'] === null);
        }
        $now = $this->app->date->get($c, $gm);
        $this->app->render('note_form', ['fieldsets' => $this->fieldsets($c, $in), 'starters' => $note ? null : $this->app->templates->starters($c), 'calendars' => $calendars = $this->app->date->calendars($c, $gm), 'today' => $now && $now['date'] ? self::dateFields(new NoteDate($now['note']['uid'], $now['date'], $now['date']), '') : null,
            'lostCalendar' => $note !== null && $this->datedElsewhere($c, $note, $calendars), 'parents' => $parents, 'title' => $note ? "Edit {$note['title']}" : 'New note', 'ctx' => $c, 'note' => $note, 'in' => $in, 'error' => $error, 'notice' => $notice, 'maxBytes' => ImageStore::maxBytes(), 'images' => array_column($this->app->images->all($c), 'name')]);
    }

    /**
     * The fields for every type, so the form can change with the type. A campaign has its own system, a world those of all its
     * campaigns. What is written for other systems is not in the form, and saving keeps it.
     *
     * @return list<array{system:string,name:string,type:string,groups:array,left:array<string,string>}>
     */
    private function fieldsets(array $c, array $in): array
    {
        $out = [];
        $sets = $this->app->fields->sets($c);
        $used = $this->app->fields->used($c);
        foreach (array_unique([...$used, ...($c['is_world'] ? array_map('strval', array_keys($in['stats'])) : [])]) as $id) {
            foreach (array_keys(Types::ALL) as $type) {
                [$groups, $left] = Fields::arrange($sets[$id]['types'][$type] ?? [], $in['stats'][$id] ?? []);
                $left = $type === $in['type'] ? $left : [];
                if ($groups || $left) {
                    $out[] = ['system' => $id, 'name' => $sets[$id]['name'] ?? $id, 'type' => $type, 'groups' => $groups, 'left' => $left];
                }
            }
        }
        return $out;
    }

    /**
     * Filters and sorts a list by the tags and fields chosen in the address. Only what the viewer can see counts, so nobody can find
     * out a hidden value by filtering on it.
     *
     * @return array{list<array>,array{fields:array<string,array{name:string,system:string}>,rows:list<array>,sort:string,down:bool,columns:list<string>,values:array,all:int,tags:array<string,array{name:string,notes:int}>,tagged:list<string>}}
     */
    private function byFields(array $c, string $type, array $notes): array
    {
        $values = $this->app->notes->stats($c, $c['viewer'], $type);
        $used = array_fill_keys(array_merge([], ...array_map(array_keys(...), array_values($values))), true);
        $fields = [];
        foreach ($this->app->fields->used($c) as $id) {
            $set = $this->app->fields->sets($c)[$id];
            foreach ($set['types'][$type] ?? [] as $g) {
                foreach ($g['fields'] as $f) {
                    $key = Fields::fieldKey($id, $type, $f);
                    if (isset($used[$key])) {
                        $fields[$key] = ['name' => $f, 'system' => $set['name']];
                    }
                }
            }
        }
        $get = fn (string $k, int $i): string => is_string($_GET[$k][$i] ?? null) ? mb_substr(trim($_GET[$k][$i]), 0, 100) : '';
        $rows = [];
        for ($i = 0; $i < 4; $i++) {
            if (isset($fields[$get('field', $i)])) {
                $rows[] = ['field' => $get('field', $i), 'from' => $get('from', $i), 'to' => $get('to', $i), 'has' => $get('has', $i)];
            }
        }
        $all = count($notes);
        $tags = [];
        $tagsOf = [];
        foreach ($this->app->notes->tags($c, $notes) as $uid => $names) {
            foreach ($names as $name) {
                $key = Fields::key($name);
                if (!isset($tagsOf[$uid][$key])) {
                    $tagsOf[$uid][$key] = true;
                    $tags[$key] = ['name' => $tags[$key]['name'] ?? $name, 'notes' => ($tags[$key]['notes'] ?? 0) + 1];
                }
            }
        }
        uasort($tags, fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));
        $tagged = array_values(array_filter(is_array($_GET['tag'] ?? null) ? $_GET['tag'] : [], fn ($t) => is_string($t) && isset($tags[$t])));
        $notes = array_filter($notes, fn ($n) => array_all($tagged, fn ($t) => isset($tagsOf[$n['uid']][$t])));
        foreach ($rows as $r) {
            $from = Fields::number($r['from']);
            $to = Fields::number($r['to']);
            if ($from !== null || $to !== null || $r['has'] !== '') {
                $notes = array_filter($notes, function ($n) use ($r, $from, $to, $values): bool {
                    $x = $values[$n['uid']][$r['field']] ?? null;
                    return $x !== null && ($from === null || ($x['number'] !== null && $x['number'] >= $from)) && ($to === null || ($x['number'] !== null && $x['number'] <= $to))
                        && ($r['has'] === '' || mb_stripos($x['value'], $r['has']) !== false);
                });
            }
        }
        $sort = isset($fields[App::query('sort')]) ? App::query('sort') : '';
        $down = App::query('down') === '1';
        if ($sort !== '') {
            usort($notes, function ($a, $b) use ($values, $sort, $down): int {
                [$x, $y] = [$values[$a['uid']][$sort] ?? null, $values[$b['uid']][$sort] ?? null];
                if ($x === null || $y === null) {
                    return ($x === null) <=> ($y === null); // those without it are last, whichever way
                }
                // Numbers before words.
                $d = [$x['number'] === null, $x['number']] <=> [$y['number'] === null, $y['number']] ?: strnatcasecmp($x['value'], $y['value']);
                return $down ? -$d : $d;
            });
        }
        $columns = array_values(array_unique([...array_column($rows, 'field'), ...array_filter([$sort], 'strlen')]));
        return [array_values($notes), ['fields' => $fields, 'rows' => $rows, 'sort' => $sort, 'down' => $down, 'columns' => $columns, 'values' => $values, 'all' => $all, 'tags' => $tags, 'tagged' => $tagged]];
    }

    /** The date as the fields of the form. A month is written as calendar:number, so choosing it also chooses the calendar. */
    private static function dateFields(?NoteDate $d, string $played): array
    {
        $fields = fn (string $w, ?array $x): array => ["{$w}_day" => (string) ($x[2] ?? ''), "{$w}_month" => $x ? "$d->calendar:$x[1]" : '', "{$w}_year" => (string) ($x[0] ?? '')];
        return $fields('first', $d?->start) + $fields('last', $d && $d->end !== $d->start ? $d->end : null) + ['yearly' => $d?->yearly ? '1' : '', 'played' => $played];
    }

    /** @throws NoteException that explains what is wrong with the date in the form */
    private function dateFrom(array $c, ?array $note, array $in): ?NoteDate
    {
        if ($in['type'] === 'session' && $in['played'] !== '' && self::realDate($in['played']) === null) {
            throw new NoteException('Write the date you played as year-month-day, such as 2026-12-31.');
        }
        $calendars = $this->app->date->calendars($c, new Viewer($this->app->db, (int) $c['id'], true, 0));
        $empty = fn (string $w): bool => trim($in["{$w}_day"] . $in["{$w}_month"] . $in["{$w}_year"]) === '';
        if ($empty('first') && $empty('last')) {
            // A date the form could not show is kept.
            return $note !== null && $this->datedElsewhere($c, $note, $calendars) ? NoteDate::read($this->app->notes->read($c, $note)[0]->meta) : null;
        }
        [$uid, $month] = explode(':', $in['first_month']) + ['', '0'];
        $cal = $calendars[$uid]['calendar'] ?? throw new NoteException('Choose the month of the first day.');
        $name = $calendars[$uid]['note']['title'];
        $read = function (string $w, ?array $like) use ($in, $uid, $month, $cal, $name): array {
            [$u, $m] = $in["{$w}_month"] === '' ? [$uid, $month] : explode(':', $in["{$w}_month"]) + ['', '0'];
            if ($u !== $uid) {
                throw new NoteException('The first and the last day must be in the same calendar.');
            }
            $int = fn (string $s): ?int => ($n = filter_var(trim($s), FILTER_VALIDATE_INT)) === false ? null : $n;
            $year = trim($in["{$w}_year"]) === '' ? $like[0] ?? null : $int($in["{$w}_year"]);
            $day = trim($in["{$w}_day"]) === '' && ($cal->months[(int) $m - 1]['festival'] ?? false) ? 1 : $int($in["{$w}_day"]);
            if ($year === null || $day === null || !$cal->valid([$year, (int) $m, $day])) {
                throw new NoteException("The $w day does not exist in {$name}. Write a day, a month and a year.");
            }
            return [$year, (int) $m, $day];
        };
        $start = $read('first', null);
        $end = $empty('last') ? $start : $read('last', $start);
        $date = new NoteDate($uid, $start, $end, $in['yearly'] !== '' && $in['type'] !== 'session');
        if (!$date->fits($cal)) {
            throw new NoteException('The last day is before the first day.');
        }
        if ($date->yearly && $cal->number($end) - $cal->number($start) >= $cal->number([$start[0] + 1, 1, 1]) - $cal->number([$start[0], 1, 1])) {
            throw new NoteException('Something that repeats every year must be shorter than a year.');
        }
        $shared = $note === null ? $in['scope'] !== 'campaign' : $note['campaign_id'] === null || $in['scope'] !== 'campaign';
        if ($shared && $calendars[$uid]['note']['campaign_id'] !== null) {
            throw new NoteException("{$name} belongs to this campaign only, so a note shared by the world cannot use it.");
        }
        return $date;
    }

    /** Whether a note has a date in a calendar that is gone or cannot be read. */
    private function datedElsewhere(array $c, array $note, array $calendars): bool
    {
        $uid = $this->app->db->value('SELECT calendar_uid FROM {note_dates} WHERE note_id = ?', [$note['id']]);
        return is_string($uid) && !isset($calendars[$uid]);
    }

    public static function realDate(mixed $s): ?\DateTimeImmutable
    {
        $d = is_string($s) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $s, new \DateTimeZone('UTC')) : false;
        return $d && $d->format('Y-m-d') === $s ? $d : null;
    }

    private static function toForm(Document $doc, array $note): array
    {
        return ['type' => $note['type'], 'title' => $note['title'], 'parent' => (string) $note['parent_uid'], 'scope' => $note['campaign_id'] === null ? 'world' : 'campaign',
            'aliases' => implode(', ', $doc->list('aliases')), 'tags' => implode(', ', $doc->list('tags')), 'properties' => $doc->propertyLines(), 'body' => $doc->body, 'stats' => $doc->stats(), 'opponents' => Encounter::read($doc->meta),
            'image' => is_string($doc->meta['image'] ?? null) ? $doc->meta['image'] : ''];
    }

    /** The control for changing who sees a note, or a secret in it. show() has put `may_publish` in $c. */
    public static function revealControl(array $c, string $uid, string $key, array $to): string
    {
        $public = in_array(Reveals::EVERYONE, $to, true);
        $label = $c['is_world'] ? ($public ? 'Public' : 'Not public') : ($to ? 'Revealed to ' . self::audience($to, $c['players']) : 'Hidden');
        $h = '<details class="reveal"><summary>' . e($label) . '</summary><form method="post" action="' . url("/{$c['path']}/note/$uid/reveal") . '">' . csrf()
            . '<input type="hidden" name="secret" value="' . e($key) . '"><fieldset><legend>Who can see this?</legend>';
        foreach ($c['is_world'] ? [] : [['id' => 0, 'username' => 'The whole party'], ...$c['players']] as $p) {
            $h .= '<label><input type="checkbox" name="to[]" value="' . (int) $p['id'] . '"' . (in_array((int) $p['id'], $to, true) ? ' checked' : '') . '> ' . e($p['username']) . '</label>';
        }
        if ($c['may_publish']) {
            $h .= '<label class="everyone"><input type="checkbox" name="public" value="1"' . ($public ? ' checked' : '') . '> Everyone</label><small>'
                . ($c['public_reach'] ?? '') . '</small>';
        } elseif ($public) {
            $h .= '<small>Everyone can see it already. Only those who edit the world can change that.</small>';
        }
        return $h . '</fieldset><button>Update</button></form></details>';
    }

    private static function audience(array $to, array $players): string
    {
        if (in_array(Reveals::EVERYONE, $to, true)) {
            return 'everyone';
        }
        if (in_array(0, $to, true)) {
            return 'the whole party';
        }
        $names = array_column($players, 'username', 'id');
        return implode(', ', array_map(fn ($id) => $names[$id] ?? 'a former player', $to));
    }

    /** @return array<string,string> note uid => who can see it, for the game master's lists */
    private function status(array $c): array
    {
        return array_map(fn ($to) => self::audience($to, $c['players']), $this->audiences($c));
    }

}
