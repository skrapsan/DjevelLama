<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

/** One day written in two calendars, which links them. Kept as `same_day` in the properties of the first calendar's file. */
final class SameDay
{
    /**
     * @param array{int,int,int} $date in the calendar whose file this is in
     * @param array{int,int,int} $other the same day in the other calendar
     */
    public function __construct(public readonly array $date, public readonly string $calendar, public readonly array $other)
    {
    }

    public static function read(array $meta): ?self
    {
        $s = $meta['same_day'] ?? null;
        // Each half is a date like that of a note, so the same rules decide what counts as one.
        $half = fn (string $k): ?NoteDate => is_array($s) ? NoteDate::read(['game_date' => ['calendar' => $s['calendar'] ?? null, 'start' => $s[$k] ?? null]]) : null;
        [$a, $b] = [$half('date'), $half('other')];
        return $a !== null && $b !== null ? new self($a->start, $a->calendar, $b->start) : null;
    }

    public function toArray(): array
    {
        return ['date' => $this->date, 'calendar' => $this->calendar, 'other' => $this->other];
    }

    /**
     * @param string $of the calendar this link is kept in
     * @param array<int,int> $moved old month number => new one, in the calendar that changed
     */
    public function monthsMoved(string $of, string $changed, array $moved): self
    {
        $move = fn (array $d): array => [$d[0], $moved[$d[1]] ?? 0, $d[2]];
        return new self($of === $changed ? $move($this->date) : $this->date, $this->calendar, $this->calendar === $changed ? $move($this->other) : $this->other);
    }

    /**
     * How to count days in one calendar as days in another, through any number of links.
     *
     * @param array<string,array{calendar:Calendar,same:?SameDay}> $calendars by uid
     * @return array<string,int> uid => what to add to its day numbers to get those of $uid. Calendars without a link are left out.
     */
    public static function offsets(array $calendars, string $uid): array
    {
        $edges = [];
        foreach ($calendars as $a => ['calendar' => $cal, 'same' => $same]) {
            $a = (string) $a; // PHP makes a number of a key with only digits
            $b = $same?->calendar;
            if ($b === null || $b === $a || !isset($calendars[$b]) || !$cal->valid($same->date) || !$calendars[$b]['calendar']->valid($same->other)) {
                continue;
            }
            $diff = $cal->number($same->date) - $calendars[$b]['calendar']->number($same->other);
            $edges[$a][] = [$b, $diff];
            $edges[$b][] = [$a, -$diff];
        }
        $found = [$uid => 0];
        for ($queue = [$uid]; $queue; ) {
            $x = array_shift($queue);
            foreach ($edges[$x] ?? [] as [$y, $diff]) {
                if (!isset($found[$y])) {
                    $found[$y] = $found[$x] + $diff;
                    $queue[] = $y;
                }
            }
        }
        return $found;
    }
}
