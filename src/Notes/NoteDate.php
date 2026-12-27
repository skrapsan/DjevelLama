<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

/** When a note happens in the game world, kept as `game_date` in the properties at the top of its file. */
final class NoteDate
{
    /**
     * @param array{int,int,int} $start
     * @param array{int,int,int} $end the last day, which is the same as the first for a single day
     */
    public function __construct(public readonly string $calendar, public readonly array $start, public readonly array $end, public readonly bool $yearly = false)
    {
    }

    /** Null for anything that is not a date. Whether the days exist is up to the calendar. */
    public static function read(array $meta): ?self
    {
        $d = $meta['game_date'] ?? null;
        if (!is_array($d) || !is_string($d['calendar'] ?? null) || !preg_match('/^[a-z0-9]{12}$/D', $d['calendar'])) {
            return null;
        }
        $isDate = fn ($x): bool => is_array($x) && array_is_list($x) && count($x) === 3 && array_all($x, fn ($n) => is_int($n))
            && abs($x[0]) <= Calendar::MAX_YEAR && $x[1] >= 0 && $x[1] <= 60 && $x[2] >= 0 && $x[2] <= 1000;
        $start = $d['start'] ?? null;
        $end = $d['end'] ?? $start;
        return $isDate($start) && $isDate($end) ? new self($d['calendar'], $start, $end, ($d['yearly'] ?? false) === true) : null;
    }

    public function toArray(): array
    {
        return ['calendar' => $this->calendar, 'start' => $this->start] + ($this->end !== $this->start ? ['end' => $this->end] : []) + ($this->yearly ? ['yearly' => true] : []);
    }

    /** @param array<int,int> $moved old month number => new one. A month that is not listed is gone, and becomes 0. */
    public function monthsMoved(array $moved): self
    {
        $move = fn (array $d): array => [$d[0], $moved[$d[1]] ?? 0, $d[2]];
        return new self($this->calendar, $move($this->start), $move($this->end), $this->yearly);
    }

    public function fits(Calendar $c): bool
    {
        return $c->valid($this->start) && $c->valid($this->end) && $c->number($this->end) >= $c->number($this->start);
    }

    /**
     * The times it happens between two days, both included.
     *
     * @return list<array{int,int}> the numbers of the first and last day of each
     */
    public function between(Calendar $c, int $from, int $to): array
    {
        if (!$this->fits($c)) {
            return [];
        }
        $length = $c->number($this->end) - $c->number($this->start);
        [$year, $month, $day] = $this->start;
        $found = [];
        // One that started the year before may still be going on.
        for ($y = $this->yearly ? max($year, $c->date($from)[0] - 1) : $year, $last = $this->yearly ? $c->date($to)[0] : $year; $y <= $last; $y++) {
            if (!$c->valid([$y, $month, $day])) {
                continue; // a day that only leap years have
            }
            $first = $c->number([$y, $month, $day]);
            $end = [$y + $this->end[0] - $year, $this->end[1], $this->end[2]];
            $end = $c->valid($end) ? $c->number($end) : $first + $length;
            if ($first <= $to && $end >= $from) {
                $found[] = [$first, $end];
            }
        }
        return $found;
    }

    public function format(Calendar $c): string
    {
        $days = $c->number($this->end) - $c->number($this->start) + 1;
        return $c->formatRange($this->start, $this->end) . ($days > 1 ? ", $days days" : '') . ($this->yearly ? ', and every year after' : '');
    }
}
