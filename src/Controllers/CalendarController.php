<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\{HttpError, Redirect};
use DjevelLama\Notes\{Calendar, CampaignDate, Document, NoteException, Viewer};

/** Sets up calendars and moves the campaign's current date. NoteController shows the calendar itself. */
final class CalendarController extends Controller
{
    /** What the month view needs, from the address and the campaign's current date. */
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
        $today = $mine ? $now['date'] : null;
        $number = fn (string $k): ?int => ($n = filter_var(App::query($k), FILTER_VALIDATE_INT)) === false ? null : $n;
        $year = max(-Calendar::MAX_YEAR, min(Calendar::MAX_YEAR, $number('year') ?? $today[0] ?? 1));
        $month = max(1, min(count($cal->months), $number('month') ?? ($number('year') === null ? $today[1] ?? 1 : 1)));
        $day = [$year, $month, $number('day') ?? 0];
        $page = $cal->page($year, $month);
        $chosen = $cal->valid($day) ? $day : null;
        $shown = $chosen ?? $today;
        $dated = $app->date->dated($c, $v, $note['uid']);
        $from = $cal->number([$year, $page['before'][0] ?? $page['month'], 1]);
        $last = array_last($page['after']) ?? $page['month'];
        $on = $shown === null ? 0 : $cal->number($shown);
        return ['calendar' => $cal, 'error' => '', 'year' => $year, 'today' => $today, 'lost' => $mine && $today === null, 'other' => $now !== null && !$mine ? $now['note'] : null,
            'chosen' => $chosen, 'shown' => $shown, 'events' => CampaignDate::between($cal, $dated, $from, $cal->number([$year, $last, $cal->daysIn($year, $last)])),
            'on_day' => $shown === null ? [] : CampaignDate::between($cal, $dated, $on, $on),
            'misfits' => $c['can_edit'] ? array_column(array_filter($dated, fn ($d) => !$d['date']->fits($cal)), 'note') : [],
            'revealed' => $c['can_edit'] ? array_column($app->db->all("SELECT DISTINCT note_uid FROM {reveals} WHERE campaign_id = ? AND secret_key = ''", [$c['id']]), 'note_uid', 'note_uid') : null] + $page;
    }

    public function form(string $slug, string $uid): void
    {
        [$c, $note, $doc, $hash] = $this->calendarNote($slug, $uid);
        try {
            $cal = CampaignDate::calendar($doc) ?? throw new Redirect("/c/$slug/note/$uid");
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
            throw new Redirect("/c/$slug/note/$uid");
        }
        $this->app->notes->changeMeta($c, $note, $hash, ['calendar' => $cal->toArray()]);
        throw new Redirect("/c/$slug/note/$uid/calendar");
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
        $misfits = count(array_filter($this->app->date->dated($c, $this->gm($c), $uid), fn ($d) => !$d['date']->fits($cal)));
        $now = $this->app->date->get($this->campaign($slug), $this->gm($c));
        App::flash('Saved.' . ($now !== null && $now['note']['uid'] === $uid && $now['date'] === null ? ' The current date no longer exists in this calendar, so set it again.' : '')
            . ($misfits ? ' ' . ($misfits === 1 ? 'One note has a date that' : "$misfits notes have dates that") . ' no longer exist' . ($misfits === 1 ? 's' : '') . '. See the list under the month.' : ''));
        throw new Redirect("/c/$slug/note/$uid");
    }

    /** Sets the current date to a day in this calendar. */
    public function setDate(string $slug, string $uid): void
    {
        [$c, $note, $doc] = $this->calendarNote($slug, $uid);
        $cal = CampaignDate::calendar($doc) ?? throw App::notFound();
        $date = array_map(fn ($k) => (int) App::post($k), ['year', 'month', 'day']);
        if (!$cal->valid($date)) {
            App::flash('That day does not exist in this calendar.');
            throw new Redirect("/c/$slug/note/$uid");
        }
        $this->app->date->set($c, $uid, $date);
        App::flash('The current date is now ' . $cal->format($date, true) . '.');
        throw new Redirect("/c/$slug/note/$uid");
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
