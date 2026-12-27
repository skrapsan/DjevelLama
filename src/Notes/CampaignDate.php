<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

use DjevelLama\Db;

/** The current date of a campaign in the game world, and the calendar it is written in. */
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

    public function set(array $c, string $calendarUid, array $date): void
    {
        $this->db->run('UPDATE {campaigns} SET calendar_uid = ?, today_year = ?, today_month = ?, today_day = ? WHERE id = ?', [$calendarUid, ...$date, $c['id']]);
    }

    /**
     * Follows months to their new place after a calendar has changed, in every campaign that uses it.
     *
     * @param array<int,int> $moved old month number => new one. A month that is not listed is gone.
     */
    public function monthsMoved(string $calendarUid, array $moved): void
    {
        foreach ($this->db->all('SELECT id, today_month FROM {campaigns} WHERE calendar_uid = ?', [$calendarUid]) as $r) {
            $this->db->run('UPDATE {campaigns} SET today_month = ? WHERE id = ?', [$moved[(int) $r['today_month']] ?? 0, $r['id']]);
        }
    }
}
