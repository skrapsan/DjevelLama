<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\{HttpError, Redirect};
use DjevelLama\Notes\{Calendar, CampaignDate, Document, NoteException, SameDay, Types, Viewer};

/** Sets up calendars and moves the campaign's current date. NoteController shows the calendar itself. */
final class CalendarController extends Controller
{
    /** What the month, week and day views need, from the address and the campaign's current date. */
    public static function view(App $app, array $c, array $note, Document $doc, Viewer $v): array
    {
        try {
            $cal = CampaignDate::calendar($doc);
        } catch (NoteException $e) {
            return ['calendar' => null, 'error' => $e->getMessage()];
        }
        if ($cal === null) {
            return ['calendar' => null, 'error' => ''];
        }
        $now = $app->date->get($c, $v);
        $mine = $now !== null && $now['note']['uid'] === $note['uid'];
        $today = $app->date->today($c, $v, $note['uid']);
        $dated = $app->date->dated($c, $v, $note['uid']);
        // Without a current date, open the calendar where something happens.
        $starts = $today !== null ? [] : array_map(fn ($d) => $cal->date($d['calendar']->number($d['date']->start) + $d['offset']), array_filter($dated, fn ($d) => $d['date']->fits($d['calendar'])));
        $at = $today ?? ($starts ? max(array_filter($starts, $cal->valid(...)) ?: [[1, 1, 1]]) : null);
        $number = fn (string $k): ?int => ($n = filter_var(App::query($k), FILTER_VALIDATE_INT)) === false ? null : $n;
        $year = max(-Calendar::MAX_YEAR, min(Calendar::MAX_YEAR, $number('year') ?? $at[0] ?? 1));
        $month = max(1, min(count($cal->months), $number('month') ?? ($number('year') === null ? $at[1] ?? 1 : 1)));
        $day = [$year, $month, $number('day') ?? 0];
        $page = $cal->page($year, $month);
        $chosen = $cal->valid($day) ? $day : null;
        $view = in_array(App::query('view'), ['week', 'day'], true) ? App::query('view') : 'month';
        $days = [];
        if ($view !== 'month') {
            $chosen ??= $number('year') === null && $at !== null && $cal->valid($at) ? $at : [$year, $page['month'], 1];
            $days = $view === 'week' ? $cal->week($chosen) : [$chosen];
            [$year] = $chosen;
            $from = $cal->number($days[0]);
            $to = $cal->number(array_last($days));
            [$back, $next] = array_map(fn ($n) => $cal->valid($d = $cal->date($n)) ? $d : null, [$from - 1, $to + 1]);
        } else {
            $from = $cal->number([$year, $page['before'][0] ?? $page['month'], 1]);
            $last = array_last($page['after']) ?? $page['month'];
            $to = $cal->number([$year, $last, $cal->daysIn($year, $last)]);
            [$back, $next] = [$cal->turn($year, $page['month'], -1), $cal->turn($year, $page['month'], 1)];
        }
        $shown = $view === 'week' ? null : $chosen ?? $today;
        $on = $shown === null ? 0 : $cal->number($shown);
        // Only a campaign has notes of two kinds in its calendars: its own and those of the world.
        $only = (int) $c['id'] !== 0 && in_array(App::query('only'), ['world', 'campaign'], true) ? App::query('only') : '';
        $picked = $only === '' ? $dated : array_filter($dated, fn ($d) => ($d['note']['campaign_id'] === null) === ($only === 'world'));
        return ['calendar' => $cal, 'error' => '', 'view' => $view, 'days' => $days, 'back' => $back, 'next' => $next, 'only' => $only, 'year' => $year, 'today' => $today, 'lost' => $mine && $today === null, 'other' => $now !== null && !$mine ? $now['note'] : null,
            'chosen' => $chosen, 'shown' => $shown, 'events' => CampaignDate::between($picked, $from, $to),
            'on_day' => $shown === null ? [] : CampaignDate::between($picked, $on, $on),
            'misfits' => $c['can_edit'] ? array_column(self::misfits($dated, $note['uid']), 'note') : [],
            'elsewhere' => $shown === null ? [] : $app->date->elsewhere($c, $v, $note['uid'], $shown, $shown), 'links' => $c['can_edit'] ? self::links($all = $app->date->calendars($c, $v), $note['uid']) : [],
            'can_link' => $c['can_edit'] && $all[$note['uid']]['same'] === null && count($all) > count($app->date->linked($c, $v, $note['uid'])),
            'revealed' => $c['can_edit'] && !$c['is_world'] ? $app->reveals->notes($c) : null] + $page;
    }

    public function form(string $slug, string $uid): void
    {
        [$c, $note, $doc, $hash] = $this->calendarNote($slug, $uid);
        try {
            $cal = CampaignDate::calendar($doc) ?? throw new Redirect("/$slug/note/$uid");
        } catch (NoteException $e) {
            throw new HttpError(422, $e->getMessage() . ' Correct the calendar in its file.');
        }
        $in = $cal->toArray() + ['moons' => [], 'weekdays' => [], 'leap' => [], 'suffix' => ''];
        foreach ($in['months'] as $i => &$m) {
            $m['was'] = $i + 1;
        }
        $this->showForm($c, $note, $in, $hash);
    }

    public function start(string $slug, string $uid): void
    {
        [$c, $note, $doc, $hash] = $this->calendarNote($slug, $uid);
        $cal = Calendar::preset(App::post('start')) ?? throw new HttpError(422, 'Choose what to start from.');
        if (isset($doc->meta['calendar'])) {
            App::flash('This calendar has already been set up.');
            throw new Redirect("/$slug/note/$uid");
        }
        $this->app->notes->changeMeta($c, $note, $hash, ['calendar' => $cal->toArray()]);
        throw new Redirect("/$slug/note/$uid/calendar");
    }

    public function save(string $slug, string $uid): void
    {
        [$c, $note] = $this->calendarNote($slug, $uid);
        $in = ['suffix' => App::post('suffix'), 'first_weekday' => App::post('first_weekday'), 'weekdays' => preg_split('/\R/', App::post('weekdays')),
            'leap' => ['every' => App::post('leap_every') ?: 0, 'except' => App::post('leap_except') ?: 0, 'unless' => App::post('leap_unless') ?: 0], 'months' => [], 'moons' => []];
        // A row counts once something has been written in it.
        foreach (self::rows('months', ['name', 'days', 'leap', 'kind', 'was']) as $m) {
            if ($m['name'] !== '' || $m['days'] !== '') {
                $in['months'][] = ['name' => $m['name'], 'days' => $m['days'] === '' ? 0 : $m['days'], 'festival' => $m['kind'] === 'festival', 'was' => (int) $m['was']] + ($m['leap'] === '' ? [] : ['leap' => $m['leap']]);
            }
        }
        foreach (self::rows('moons', ['name', 'cycle', 'year', 'month', 'day']) as $m) {
            if ($m['name'] !== '' || $m['cycle'] !== '') {
                // The month is chosen by its old number, since the list is from before the changes.
                $month = array_search((int) $m['month'], array_column($in['months'], 'was'), true);
                $in['moons'][] = ['name' => $m['name'], 'cycle' => str_replace(',', '.', $m['cycle']), 'full' => [(int) $m['year'], $month === false ? 0 : $month + 1, (int) $m['day']]];
            }
        }
        try {
            $cal = Calendar::create($in);
            $this->app->notes->changeMeta($c, $note, App::post('hash'), ['calendar' => $cal->toArray()]);
        } catch (NoteException $e) {
            http_response_code(422);
            $this->showForm($c, $note, $in, App::post('hash'), $e->getMessage());
            return;
        }
        $moved = [];
        foreach ($in['months'] as $i => $m) {
            if ($m['was'] > 0) {
                $moved[$m['was']] ??= $i + 1;
            }
        }
        $this->app->date->monthsMoved($c, $uid, $moved);
        $misfits = count(self::misfits($this->app->date->dated($c, $this->gm($c), $uid), $uid));
        $now = $this->app->date->get($this->campaign($slug), $this->gm($c));
        App::flash('Saved.' . ($now !== null && $now['note']['uid'] === $uid && $now['date'] === null ? ' The current date no longer exists in this calendar, so set it again.' : '')
            . ($misfits ? ' ' . ($misfits === 1 ? 'One note has a date that' : "$misfits notes have dates that") . ' no longer exist' . ($misfits === 1 ? 's' : '') . '. See the list under the month.' : ''));
        throw new Redirect("/$slug/note/$uid");
    }

    /** Sets the current date to a day in this calendar. */
    public function setDate(string $slug, string $uid): void
    {
        [$c, $note, $doc] = $this->calendarNote($slug, $uid);
        $cal = CampaignDate::calendar($doc) ?? throw App::notFound();
        $date = array_map(fn ($k) => (int) App::post($k), ['year', 'month', 'day']);
        if (!$cal->valid($date)) {
            App::flash('That day does not exist in this calendar.');
            throw new Redirect("/$slug/note/$uid");
        }
        $this->app->date->set($c, $uid, $date);
        App::flash('The current date is now ' . $cal->format($date, true) . '.');
        throw new Redirect("/$slug/note/$uid");
    }

    public function linkForm(string $slug, string $uid): void
    {
        [$c, $note, $doc, $hash] = $this->calendarNote($slug, $uid);
        $same = SameDay::read($doc->meta);
        $start = $same->date ?? $this->app->date->today($c, $this->gm($c), $uid);
        $this->showLinkForm($c, $note, ['day' => $start[2] ?? '', 'month' => $start[1] ?? '', 'year' => $start[0] ?? '', 'other_day' => $same->other[2] ?? '',
            'other_month' => $same ? "$same->calendar:{$same->other[1]}" : '', 'other_year' => $same->other[0] ?? '', 'hash' => $hash], $same !== null);
    }

    /** Links this calendar to another by a day that is the same in both. */
    public function link(string $slug, string $uid): void
    {
        [$c, $note, $doc] = $this->calendarNote($slug, $uid);
        $in = [];
        foreach (['day', 'month', 'year', 'other_day', 'other_month', 'other_year', 'hash'] as $k) {
            $in[$k] = trim(App::post($k));
        }
        try {
            if (App::post('action') === 'remove') {
                $this->app->notes->changeMeta($c, $note, $in['hash'], ['same_day' => []]);
                App::flash('The calendars are no longer linked.');
                throw new Redirect("/$slug/note/$uid");
            }
            $all = $this->app->date->calendars($c, $this->gm($c));
            $own = $all[$uid] ?? throw App::notFound();
            [$to, $otherMonth] = explode(':', $in['other_month']) + ['', '0'];
            $other = $to === $uid ? null : $all[$to] ?? null;
            if ($other === null) {
                throw new NoteException('Choose a month in the other calendar.');
            }
            $read = function (array $calendar, string $day, string $month, string $year): array {
                $date = array_map(fn ($s) => filter_var($s, FILTER_VALIDATE_INT), [$year, $month, $day !== '' ? $day : '1']);
                return !in_array(false, $date, true) && $calendar['calendar']->valid($date) ? $date
                    : throw new NoteException("That day does not exist in {$calendar['note']['title']}. Write a day, a month and a year.");
            };
            $same = new SameDay($read($own, $in['day'], $in['month'], $in['year']), $to, $read($other, $in['other_day'], $otherMonth, $in['other_year']));
            if ($note['campaign_id'] === null && $other['note']['campaign_id'] !== null) {
                throw new NoteException("{$other['note']['title']} belongs to this campaign only. Link from that calendar to this one instead.");
            }
            $all[$uid]['same'] = null;
            if (isset(SameDay::offsets($all, $to)[$uid])) {
                throw new NoteException("{$other['note']['title']} is already linked to {$note['title']}, directly or through another calendar. Change or remove that link first.");
            }
            $this->app->notes->changeMeta($c, $note, $in['hash'], ['same_day' => $same->toArray()]);
        } catch (NoteException $e) {
            http_response_code(422);
            $this->showLinkForm($c, $note, $in, SameDay::read($doc->meta) !== null, $e->getMessage());
            return;
        }
        App::flash("Linked to {$other['note']['title']}. Dates are now shown in both.");
        throw new Redirect("/$slug/note/$uid");
    }

    /** Everything with a date, in the order it happens. */
    public function timeline(string $slug): void
    {
        $c = $this->campaign($slug);
        $this->app->render('timeline', self::timelineData($this->app, $c, $c['viewer']));
    }

    /** What the timeline needs, with only what the viewer may see. */
    public static function timelineData(App $app, array $c, Viewer $v): array
    {
        $calendars = $app->date->calendars($c, $v);
        $now = $app->date->get($c, $v);
        $uid = isset($calendars[App::query('calendar')]) ? App::query('calendar') : ($now['note']['uid'] ?? array_key_first($calendars));
        $data = ['title' => 'Timeline', 'ctx' => $c, 'calendars' => $calendars, 'uid' => $uid, 'years' => [], 'types' => [], 'tags' => [], 'type' => '', 'tag' => '', 'apart' => [], 'today' => null];
        if ($uid !== null) {
            $uid = $data['uid'] = (string) $uid;
            $calendar = $calendars[$uid]['calendar'];
            $dated = $app->date->dated($c, $v, $uid);
            $entries = [];
            foreach ($dated as $d) {
                if (!$d['date']->fits($d['calendar'])) {
                    continue; // the calendar's own page lists these
                }
                try {
                    [$doc] = $app->notes->read($c, $d['note']);
                } catch (NoteException) {
                    continue;
                }
                $first = $d['calendar']->number($d['date']->start) + $d['offset'];
                $last = $d['calendar']->number($d['date']->end) + $d['offset'];
                [$from, $to] = [$calendar->date($first), $calendar->date($last)];
                if ($calendar->valid($from) && $calendar->valid($to)) {
                    $entries[] = ['note' => $d['note'], 'first' => $first, 'last' => $last, 'year' => $from[0], 'text' => $calendar->formatRange($from, $to), 'yearly' => $d['date']->yearly,
                        'tags' => $doc->list('tags'), 'played' => $d['note']['type'] === 'session' ? NoteController::realDate($doc->meta['played'] ?? '') : null];
                }
            }
            usort($entries, CampaignDate::inOrder(...));
            $data['types'] = array_intersect_key(Types::ALL, array_flip(array_map(fn ($e) => $e['note']['type'], $entries)));
            $tags = array_merge(...array_column($entries, 'tags'));
            $data['tags'] = array_values(array_unique($tags));
            natcasesort($data['tags']);
            $data['type'] = isset($data['types'][App::query('type')]) ? App::query('type') : '';
            $data['tag'] = in_array(App::query('tag'), $data['tags'], true) ? App::query('tag') : '';
            foreach ($entries as $e) {
                if (($data['type'] === '' || $e['note']['type'] === $data['type']) && ($data['tag'] === '' || in_array($data['tag'], $e['tags'], true))) {
                    $data['years'][$e['year']][] = $e;
                }
            }
            $today = $app->date->today($c, $v, $uid);
            $data['today'] = $today === null ? null : ['number' => $calendar->number($today), 'year' => $today[0], 'text' => $calendar->format($today, true)];
            $data['apart'] = array_diff_key($calendars, $app->date->linked($c, $v, $uid));
            $data['audience'] = $c['can_edit'] && !$c['is_world'] ? $app->reveals->notes($c) : null;
        }
        return $data;
    }

    /** Moves the current date by a number of days. */
    public function moveDate(string $slug): void
    {
        $c = $this->campaignAsGm($slug);
        $now = $this->app->date->get($c, $this->gm($c));
        $days = filter_var(App::post('by') !== '' ? App::post('by') : App::post('days'), FILTER_VALIDATE_INT);
        if ($now === null || $now['date'] === null) {
            App::flash('Set the current date in the calendar first.');
        } elseif ($days === false) {
            App::flash('Write a whole number of days. Use a minus to go back.');
        } else {
            try {
                $date = $now['calendar']->add($now['date'], $days);
                $this->app->date->set($c, $now['note']['uid'], $date);
                App::flash('The current date is now ' . $now['calendar']->format($date, true) . '.');
            } catch (NoteException $e) {
                App::flash($e->getMessage());
            }
        }
        throw App::back();
    }

    /** @return array{array,array,Document,string} */
    private function calendarNote(string $slug, string $uid): array
    {
        $c = $this->campaignAsGm($slug);
        $note = $this->app->notes->find($c, $uid);
        if ($note === null || $note['type'] !== 'calendar') {
            throw App::notFound();
        }
        return [$c, $note, ...$this->app->notes->read($c, $note)];
    }

    /** Notes whose date does not exist in the calendar it is written in. */
    private static function misfits(array $dated, string $uid): array
    {
        return array_filter($dated, fn ($d) => $d['date']->calendar === $uid && !$d['date']->fits($d['calendar']));
    }

    /**
     * The links to and from a calendar.
     *
     * @return list<array{note:array,own:string,other:string,from:string}> own is empty when a day no longer exists. from is where the link is kept.
     */
    private static function links(array $calendars, string $uid): array
    {
        $found = [];
        foreach ($calendars as $a => ['calendar' => $cal, 'same' => $same, 'note' => $note]) {
            $a = (string) $a; // PHP makes a number of a key with only digits
            if ($same === null || !isset($calendars[$same->calendar], $calendars[$uid]) || ($a !== $uid && $same->calendar !== $uid)) {
                continue;
            }
            $b = $calendars[$same->calendar];
            $ok = $cal->valid($same->date) && $b['calendar']->valid($same->other);
            $texts = $ok ? [$cal->format($same->date), $b['calendar']->format($same->other)] : ['', ''];
            [$own, $other] = $a === $uid ? $texts : array_reverse($texts);
            $found[] = ['note' => $a === $uid ? $b['note'] : $note, 'own' => $own, 'other' => $other, 'from' => $a];
        }
        return $found;
    }

    private function showLinkForm(array $c, array $note, array $in, bool $exists, string $error = ''): void
    {
        $calendars = $this->app->date->calendars($c, $this->gm($c));
        if (!isset($calendars[$note['uid']]) || count($calendars) < 2) {
            throw App::notFound();
        }
        $this->app->render('calendar_link', ['title' => 'Link ' . $note['title'], 'ctx' => $c, 'note' => $note, 'in' => $in, 'exists' => $exists, 'error' => $error,
            'own' => $calendars[$note['uid']]['calendar'], 'others' => array_diff_key($calendars, [$note['uid'] => 1])]);
    }

    private function gm(array $c): Viewer
    {
        return new Viewer($this->app->db, (int) $c['id'], true, 0);
    }

    /** @return list<array<string,string>> from fields named like months[3][name] */
    private static function rows(string $name, array $keys): array
    {
        $rows = array_filter(is_array($_POST[$name] ?? null) ? $_POST[$name] : [], 'is_array');
        return array_values(array_map(fn ($r) => array_combine($keys, array_map(fn ($k) => is_string($r[$k] ?? null) ? trim($r[$k]) : '', $keys)), $rows));
    }

    private function showForm(array $c, array $note, array $in, string $hash, string $error = ''): void
    {
        $this->app->render('calendar_form', ['title' => 'Set up ' . $note['title'], 'ctx' => $c, 'note' => $note, 'in' => $in, 'hash' => $hash, 'error' => $error]);
    }
}
