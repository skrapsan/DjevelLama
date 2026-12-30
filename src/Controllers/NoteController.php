<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\{HttpError, Redirect};
use DjevelLama\Notes\{CampaignDate, Document, Hints, ImageStore, NoteDate, NoteException, Pins, Secrets, Types, Viewer, WikiLinks};

final class NoteController extends Controller
{
    public function index(string $slug, string $type): void
    {
        $c = $this->campaign($slug);
        if (!Types::valid($type)) {
            throw App::notFound();
        }
        $this->app->render('notes', ['title' => Types::plural($type), 'ctx' => $c, 'type' => $type,
            'notes' => $this->app->notes->visible($c, $c['viewer'], $type), 'status' => $this->status($c)]);
    }

    public function search(string $slug): void
    {
        $c = $this->campaign($slug);
        $q = mb_substr(App::query('q'), 0, 200);
        $this->app->render('search', ['title' => 'Search', 'ctx' => $c, 'q' => $q, 'results' => $this->app->notes->search($c, $c['viewer'], $q)]);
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
        $props = [];
        foreach ($doc->shownProperties() as $k => $v) {
            $props[$k] = preg_replace('#^<p>(.*)</p>\s*$#s', '$1', $this->app->markdown->html($v, $resolver, $pictures));
        }
        $reveals = [];
        if ($c['can_edit']) {
            foreach ($this->app->db->all('SELECT secret_key, user_id FROM {reveals} WHERE campaign_id = ? AND note_uid = ?', [$c['id'], $uid]) as $r) {
                $reveals[$r['secret_key']][] = (int) $r['user_id'];
            }
        }
        $tree = $this->app->notes->tree($c, $c['viewer']);
        $backlinks = $this->app->notes->backlinks($c, $note, $c['viewer']);
        $onMaps = $this->app->notes->onMaps($c, $note, $c['viewer'], $backlinks);
        $this->app->render('note', ['campaigns' => $c['is_world'] ? array_filter($this->campaignsIn($c), fn ($x) => in_array($x['role'], ['gm', 'cogm'], true)) : [], 'hints' => $c['can_edit'] ? Hints::count($doc->body) + count(array_diff_key($doc->properties(), $doc->shownProperties())) : 0, 'tree' => $tree, 'title' => $note['title'], 'ctx' => $c, 'note' => $note, 'doc' => $doc, 'props' => $props, 'reveals' => $reveals,
            'map' => $note['type'] === 'map' ? $this->map($c, $c['viewer'], $uid, $doc, $reveals) : null,
            'cal' => $note['type'] === 'calendar' ? CalendarController::view($this->app, $c, $note, $doc, $c['viewer']) : null,
            'when' => $this->when($c, $doc),
            'played' => $note['type'] === 'session' ? self::realDate($doc->meta['played'] ?? '') : null,
            'choices' => $note['type'] === 'map' && $c['can_edit'] ? $tree->flat() : [],
            'body' => $this->renderNodes(Secrets::parse($doc->body), $c, $c['viewer'], $uid, $resolver, $pictures, $reveals),
            'onMaps' => $onMaps, 'backlinks' => array_filter($backlinks, fn ($b) => !in_array($b['uid'], array_column($onMaps, 'uid'), true))]);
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
            'aliases' => '', 'image' => '', 'hash' => ''] + $this->app->templates->get($c, $type));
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
        if ($key !== '' && !in_array($key, $this->app->notes->secretKeys($note), true)) {
            throw App::notFound();
        }
        $allowed = [0, ...array_map(fn ($p) => (int) $p['id'], $c['players'])];
        $to = array_values(array_intersect($allowed, array_map('intval', array_filter((array) ($_POST['to'] ?? []), 'is_string'))));
        $db = $this->app->db;
        $db->transaction(function () use ($db, $c, $uid, $key, $to): void {
            $db->run('DELETE FROM {reveals} WHERE campaign_id = ? AND note_uid = ? AND secret_key = ?', [$c['id'], $uid, $key]);
            foreach ($to as $userId) {
                $db->run('INSERT INTO {reveals} VALUES (?,?,?,?,UTC_TIMESTAMP())', [$c['id'], $uid, $key, $userId]);
            }
        });
        $msg = $to ? 'Revealed to ' . self::audience($to, $c['players']) . '.' : 'Hidden from everyone but the game masters.';
        if ($key !== '' && $to && !$db->value("SELECT 1 FROM {reveals} WHERE campaign_id = ? AND note_uid = ? AND secret_key = ''", [$c['id'], $uid])) {
            $msg .= ' The note itself is still hidden, so reveal that too.';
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
        header('Content-Type: application/json');
        echo json_encode(['notes' => array_values(array_unique(array_column($this->app->notes->names($c), 'title'))),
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
        try {
            $props = Document::readProperties($in['properties']);
            $split = fn (string $s): array => (new Document(['x' => $s], ''))->list('x');
            $uid = $this->app->notes->save($c, $note, ['aliases' => $split($in['aliases']), 'tags' => $split($in['tags']), 'properties' => $props,
                'game_date' => $date = $this->dateFrom($c, $note, $in), 'played' => $in['type'] === 'session' ? $in['played'] : ''] + $in, $in['hash']);
        } catch (NoteException $e) {
            http_response_code(422);
            $this->form($c, $note, $in, $e->getMessage());
            return;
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
        $this->app->render('note_form', ['starters' => $note ? null : $this->app->templates->starters($c), 'calendars' => $calendars = $this->app->date->calendars($c, $gm), 'today' => $now && $now['date'] ? self::dateFields(new NoteDate($now['note']['uid'], $now['date'], $now['date']), '') : null,
            'lostCalendar' => $note !== null && $this->datedElsewhere($c, $note, $calendars), 'parents' => $parents, 'title' => $note ? "Edit {$note['title']}" : 'New note', 'ctx' => $c, 'note' => $note, 'in' => $in, 'error' => $error, 'notice' => $notice, 'maxBytes' => ImageStore::maxBytes(), 'images' => array_column($this->app->images->all($c), 'name')]);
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

    /**
     * The date of a note, for those who can see its calendar.
     *
     * @return ?array{text:string,url:string,note:array,also:array,closed:bool} text is empty when the date does not exist any more
     */
    private function when(array $c, Document $doc): ?array
    {
        $date = NoteDate::read($doc->meta);
        $note = $date === null ? null : $this->app->notes->find($c, $date->calendar);
        if ($note === null || $note['type'] !== 'calendar' || !$c['viewer']->canSee($note['uid'])) {
            return null;
        }
        try {
            $cal = CampaignDate::calendar($this->app->notes->read($c, $note)[0]);
        } catch (NoteException) {
            $cal = null;
        }
        $fits = $cal !== null && $date->fits($cal);
        if (!$fits && !$c['can_edit']) {
            return null;
        }
        [$y, $m, $d] = $date->start;
        return ['text' => $fits ? $date->format($cal) : '', 'url' => "/{$c['path']}/note/{$note['uid']}" . ($fits ? "?year=$y&month=$m&day=$d#calendar" : ''), 'note' => $note,
            'also' => $fits ? $this->app->date->elsewhere($c, $c['viewer'], $note['uid'], $date->start, $date->end) : [],
            'closed' => $c['can_edit'] && !$c['is_world'] && !$this->app->db->value("SELECT 1 FROM {reveals} WHERE campaign_id = ? AND note_uid = ? AND secret_key = ''", [$c['id'], $note['uid']])];
    }

    private static function toForm(Document $doc, array $note): array
    {
        return ['type' => $note['type'], 'title' => $note['title'], 'parent' => (string) $note['parent_uid'], 'scope' => $note['campaign_id'] === null ? 'world' : 'campaign',
            'aliases' => implode(', ', $doc->list('aliases')), 'tags' => implode(', ', $doc->list('tags')), 'properties' => $doc->propertyLines(), 'body' => $doc->body,
            'image' => is_string($doc->meta['image'] ?? null) ? $doc->meta['image'] : ''];
    }

    /**
     * The map's picture and the pins this person may see. Players get nothing at all for the others.
     *
     * @return ?array{src:string,width:int,height:int,pins:array<string,array>} null without a picture
     */
    private function map(array $c, Viewer $v, string $uid, Document $doc, array $reveals): ?array
    {
        $name = $doc->meta['image'] ?? null;
        $image = is_string($name) ? $this->app->images->all($c)[WikiLinks::key($name)] ?? null : null;
        if ($image === null) {
            return null;
        }
        $base = App::$base . "/{$c['path']}";
        $names = $this->app->notes->names($c);
        $audiences = $this->audiences($c);
        $pins = [];
        foreach (Pins::read($doc->meta) as $id => $p) {
            $hit = $p['note'] === '' ? null : $names[WikiLinks::key($p['note'])] ?? null;
            if (($p['note'] !== '' && !$v->seesAll && ($hit === null || !$v->canSee($hit['uid']))) || ($p['hidden'] && !$v->canSee($uid, $id))) {
                continue;
            }
            // Who is let in by the pin itself, and by its note. Null means there is no such barrier.
            $to = $p['hidden'] ? $reveals[$id] ?? [] : null;
            $noteTo = $p['note'] === '' ? null : ($hit === null ? [] : $audiences[$hit['uid']] ?? []);
            $pins[$id] = $p + [
                'title' => $p['label'] !== '' ? $p['label'] : ($hit['title'] ?? $p['note']),
                'type' => $hit['type'] ?? '',
                'url' => $hit !== null ? "$base/note/{$hit['uid']}" : ($p['note'] !== '' ? "$base/new?title=" . rawurlencode($p['note']) : ''),
                'choice' => $hit['uid'] ?? ($p['note'] !== '' ? 'keep' : ''),
'to' => $to,
                'note_hidden' => $noteTo === [] && !$c['is_world'],
                'state' => $c['is_world'] ? ($hit === null && $p['note'] !== '' ? 'is-missing' : ($p['hidden'] ? 'is-hidden' : '')) : (!$v->seesAll || ($to === null && $noteTo === null) ? '' : ($hit === null && $p['note'] !== '' ? 'is-missing'
                    : (self::anyoneInBoth($to ?? [0], $noteTo ?? [0]) ? 'is-revealed' : 'is-hidden'))),
            ];
        }
        return ['src' => "$base/image/{$image['uid']}", 'width' => (int) $image['width'], 'height' => (int) $image['height'], 'pins' => $pins];
    }

    /** Players see links to hidden or missing notes as plain text, so the two look the same. */
    private function resolver(array $c, Viewer $v): callable
    {
        $names = $this->app->notes->names($c);
        return function (string $name) use ($c, $v, $names): ?array {
            $base = App::$base . "/{$c['path']}";
            $hit = $names[WikiLinks::key($name)] ?? null;
            if ($hit !== null && $v->canSee($hit['uid'])) {
                return ["$base/note/{$hit['uid']}", 'wikilink'];
            }
            return $v->seesAll ? ["$base/new?title=" . rawurlencode($name), 'wikilink missing'] : null;
        };
    }

    /** Text and its pictures are always revealed together, so visible text may show all of its pictures. */
    private function pictures(array $c, Viewer $v): callable
    {
        $images = $this->app->images->all($c);
        return function (string $name) use ($c, $v, $images): array|string|null {
            $i = $images[WikiLinks::key($name)] ?? null;
            if ($i === null) {
                return $v->seesAll ? "Missing picture: $name" : null;
            }
            return [App::$base . "/{$c['path']}/image/{$i['uid']}", (int) $i['width'], (int) $i['height']];
        };
    }

    /** @param ?array $reveals null leaves out the reveal controls */
    private function renderNodes(array $nodes, array $c, Viewer $v, string $uid, callable $resolver, callable $pictures, ?array $reveals): string
    {
        $html = '';
        foreach ($nodes as $node) {
            if (isset($node['text'])) {
                $html .= $this->app->markdown->html(Hints::strip($node['text']), $resolver, $pictures);
                continue;
            }
            if (!$v->canSee($uid, $node['path'])) {
                continue;
            }
            $to = $reveals[$node['key']] ?? [];
            $state = $v->seesAll && !$to ? 'hidden' : 'revealed';
            $html .= '<section class="secret is-' . $state . '"><header><h4>' . e(Hints::strip($node['title']) ?: 'Secret') . '</h4>';
            if ($v->seesAll && $reveals !== null) {
                $html .= $node['key'] === Secrets::UNKEYED ? '<span>Rebuild the index to be able to reveal this</span>'
                    : self::revealControl($c, $uid, $node['key'], $to);
            }
            $html .= '</header>' . $this->renderNodes($node['children'], $c, $v, $uid, $resolver, $pictures, $reveals) . '</section>';
        }
        return $html;
    }

    public static function revealControl(array $c, string $uid, string $key, array $to): string
    {
        if ($c['is_world']) {
            return '<span>Hidden until a campaign reveals it</span>';
        }
        $label = $to ? 'Revealed to ' . self::audience($to, $c['players']) : 'Hidden';
        $h = '<details class="reveal"><summary>' . e($label) . '</summary><form method="post" action="' . url("/{$c['path']}/note/$uid/reveal") . '">' . csrf()
            . '<input type="hidden" name="secret" value="' . e($key) . '"><fieldset><legend>Who can see this?</legend>';
        foreach ([['id' => 0, 'username' => 'The whole party'], ...$c['players']] as $p) {
            $h .= '<label><input type="checkbox" name="to[]" value="' . (int) $p['id'] . '"' . (in_array((int) $p['id'], $to, true) ? ' checked' : '') . '> ' . e($p['username']) . '</label>';
        }
        return $h . '</fieldset><button>Update</button></form></details>';
    }

    private static function audience(array $to, array $players): string
    {
        if (in_array(0, $to, true)) {
            return 'the whole party';
        }
        $names = array_column($players, 'username', 'id');
        return implode(', ', array_map(fn ($id) => $names[$id] ?? 'a former player', $to));
    }

    /** Whether two lists of user ids overlap, where 0 stands for the whole party. */
    private static function anyoneInBoth(array $a, array $b): bool
    {
        return $a && $b && (in_array(0, $a, true) || in_array(0, $b, true) || array_intersect($a, $b));
    }

    /** @return array<string,string> note uid => who can see it, for the game master's lists */
    private function status(array $c): array
    {
        return array_map(fn ($to) => self::audience($to, $c['players']), $this->audiences($c));
    }

    /** @return array<string,list<int>> note uid => the users it is revealed to, 0 being the whole party. Only for game masters. */
    private function audiences(array $c): array
    {
        if (!$c['can_edit']) {
            return [];
        }
        $by = [];
        foreach ($this->app->db->all("SELECT note_uid, user_id FROM {reveals} WHERE campaign_id = ? AND secret_key = ''", [$c['id']]) as $r) {
            $by[$r['note_uid']][] = (int) $r['user_id'];
        }
        return $by;
    }
}
