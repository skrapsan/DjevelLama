<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

use DjevelLama\Db;

/** The current date of a campaign in the game world, and the notes that happen on its days. */
final class CampaignDate
{
    public function __construct(private Db $db, private NoteStore $notes)
    {
    }

    /**
     * @return ?array{note:array,calendar:Calendar,date:?array} null if there is none, or the viewer cannot see
     *     the calendar. The date is null when it does not exist in the calendar any more.
     */
    public function get(array $c, Viewer $v): ?array
    {
        $note = $c['calendar_uid'] === null ? null : $this->notes->find($c, $c['calendar_uid']);
        if ($note === null || $note['type'] !== 'calendar' || !$v->canSee($note['uid'])) {
            return null;
        }
        try {
            $calendar = self::calendar($this->notes->read($c, $note)[0]);
        } catch (NoteException) {
            return null; // the calendar's own page explains what is wrong
        }
        $date = [(int) $c['today_year'], (int) $c['today_month'], (int) $c['today_day']];
        return $calendar === null ? null : ['note' => $note, 'calendar' => $calendar, 'date' => $calendar->valid($date) ? $date : null];
    }

    /** @throws NoteException when the file has rules that make no sense */
    public static function calendar(Document $doc): ?Calendar
    {
        return is_array($doc->meta['calendar'] ?? null) ? Calendar::create($doc->meta['calendar']) : null;
    }

    /** @return array<string,array{note:array,calendar:Calendar,same:?SameDay}> the calendars someone can see that are set up, by note uid */
    public function calendars(array $c, Viewer $v): array
    {
        $found = [];
        foreach ($this->notes->visible($c, $v, 'calendar') as $note) {
            try {
                [$doc] = $this->notes->read($c, $note);
                $calendar = self::calendar($doc);
            } catch (NoteException) {
                continue;
            }
            if ($calendar !== null) {
                $found[$note['uid']] = ['note' => $note, 'calendar' => $calendar, 'same' => SameDay::read($doc->meta)];
            }
        }
        return $found;
    }

    /**
     * A calendar and those linked to it, of the ones someone can see. A link may go through a calendar they cannot see.
     *
     * @return array<string,array{note:array,calendar:Calendar,offset:int}> offset is added to day numbers to get those of $uid
     */
    public function linked(array $c, Viewer $v, string $uid): array
    {
        $all = $this->calendars($c, new Viewer($this->db, (int) $c['id'], true, 0));
        $found = [];
        foreach (isset($all[$uid]) ? SameDay::offsets($all, $uid) : [] as $other => $offset) {
            $other = (string) $other; // PHP makes a number of a key with only digits
            if ($v->canSee($other)) {
                $found[$other] = ['note' => $all[$other]['note'], 'calendar' => $all[$other]['calendar'], 'offset' => $offset];
            }
        }
        return $found;
    }

    /**
     * The same days in the other calendars that someone can see.
     *
     * @return list<array{note:array,text:string,start:array{int,int,int}}>
     */
    public function elsewhere(array $c, Viewer $v, string $uid, array $start, array $end): array
    {
        $linked = $this->linked($c, $v, $uid);
        $own = $linked[$uid]['calendar'] ?? null;
        $found = [];
        foreach ($own === null ? [] : $linked as $other => ['note' => $note, 'calendar' => $cal, 'offset' => $offset]) {
            $other = (string) $other; // PHP makes a number of a key with only digits
            [$a, $b] = [$cal->date($own->number($start) - $offset), $cal->date($own->number($end) - $offset)];
            if ($other !== $uid && $cal->valid($a) && $cal->valid($b)) {
                $found[] = ['note' => $note, 'text' => $cal->formatRange($a, $b), 'start' => $a];
            }
        }
        return $found;
    }

    /** The campaign's current date in a calendar, also if it is written in one linked to it. */
    public function today(array $c, Viewer $v, string $uid): ?array
    {
        $now = $this->get($c, $v);
        if ($now === null || $now['date'] === null || $now['note']['uid'] === $uid) {
            return $now['date'] ?? null;
        }
        $linked = $this->linked($c, $v, $uid);
        $offset = $linked[$now['note']['uid']]['offset'] ?? null;
        $date = $offset === null || !isset($linked[$uid]) ? null : $linked[$uid]['calendar']->date($now['calendar']->number($now['date']) + $offset);
        return $date !== null && $linked[$uid]['calendar']->valid($date) ? $date : null;
    }

    /** Moves the current date to a day in any calendar. The campaign keeps its own calendar if the two are linked. */
    public function moveTo(array $c, string $uid, array $date): void
    {
        $linked = $c['calendar_uid'] === null ? [] : $this->linked($c, new Viewer($this->db, (int) $c['id'], true, 0), $c['calendar_uid']);
        if (isset($linked[$uid], $linked[$c['calendar_uid']])) {
            $own = $linked[$c['calendar_uid']]['calendar'];
            $there = $own->date($linked[$uid]['calendar']->number($date) + $linked[$uid]['offset']);
            if ($own->valid($there)) {
                [$uid, $date] = [$c['calendar_uid'], $there];
            }
        }
        $this->set($c, $uid, $date);
    }

    /**
     * The notes someone can see that have a date in a calendar, or in one linked to it that they can also see.
     *
     * @return list<array{note:array,date:NoteDate,calendar:Calendar,offset:int}>
     */
    public function dated(array $c, Viewer $v, string $uid): array
    {
        $found = [];
        $date = fn (array $r, string $w): array => [(int) $r["{$w}_year"], (int) $r["{$w}_month"], (int) $r["{$w}_day"]];
        foreach ($this->linked($c, $v, $uid) as $of => ['calendar' => $calendar, 'offset' => $offset]) {
            $of = (string) $of; // PHP makes a number of a key with only digits
            $rows = $this->db->all('SELECT n.*, d.* FROM {note_dates} d JOIN {notes} n ON n.id = d.note_id
                WHERE d.calendar_uid = ? AND n.world_id = ? AND (n.campaign_id IS NULL OR n.campaign_id = ?) ORDER BY n.title', [$of, $c['world_id'], $c['id']]);
            foreach ($rows as $r) {
                if ($v->canSee($r['uid'])) {
                    $found[] = ['note' => $r, 'date' => new NoteDate($of, $date($r, 'start'), $date($r, 'end'), (bool) $r['yearly']), 'calendar' => $calendar, 'offset' => $offset];
                }
            }
        }
        return $found;
    }

    /**
     * What happens between two days, both included, in order.
     *
     * @param list<array{note:array,date:NoteDate,calendar:Calendar,offset:int}> $dated
     * @return list<array{note:array,first:int,last:int}>
     */
    public static function between(array $dated, int $from, int $to): array
    {
        $found = [];
        foreach ($dated as $d) {
            foreach ($d['date']->between($d['calendar'], $from - $d['offset'], $to - $d['offset']) as [$first, $last]) {
                $found[] = ['note' => $d['note'], 'first' => $first + $d['offset'], 'last' => $last + $d['offset']];
            }
        }
        usort($found, self::inOrder(...));
        return $found;
    }

    /** By the first day, and then the longest first. */
    public static function inOrder(array $a, array $b): int
    {
        return $a['first'] <=> $b['first'] ?: $b['last'] <=> $a['last'];
    }

    /**
     * Places what happens in a week on as few lines as possible.
     *
     * @param list<array{note:array,first:int,last:int}> $events in order
     * @return list<list<array>> lines of events that do not overlap
     */
    public static function lines(array $events): array
    {
        $lines = [];
        foreach ($events as $e) {
            for ($i = 0; isset($lines[$i]) && array_last($lines[$i])['last'] >= $e['first']; $i++);
            $lines[$i][] = $e;
        }
        return $lines;
    }

    public function set(array $c, string $calendarUid, array $date): void
    {
        $this->db->run('UPDATE {campaigns} SET calendar_uid = ?, today_year = ?, today_month = ?, today_day = ? WHERE id = ?', [$calendarUid, ...$date, $c['id']]);
    }

    /**
     * Follows months to their new place after a calendar has changed, in every campaign and note that uses it.
     *
     * @param array<int,int> $moved old month number => new one. A month that is not listed is gone.
     */
    public function monthsMoved(array $c, string $calendarUid, array $moved): void
    {
        $this->notes->monthsMoved($c, $calendarUid, $moved);
        foreach ($this->db->all('SELECT id, today_month FROM {campaigns} WHERE calendar_uid = ?', [$calendarUid]) as $r) {
            $this->db->run('UPDATE {campaigns} SET today_month = ? WHERE id = ?', [$moved[(int) $r['today_month']] ?? 0, $r['id']]);
        }
    }
}
