<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

/**
 * The rules of a calendar, kept as `calendar` in the properties at the top of its file.
 *
 * A date is [year, month, day], where month 1 is the first one listed. Festival days are listed
 * as months of their own, but do not count as days of the week. Every date also has a number,
 * the days since the first day of year 1, which is what moons and sums of days use.
 */
final class Calendar
{
    public const MAX_YEAR = 100_000;
    private const PHASES = ['Full moon', 'Last quarter', 'New moon', 'First quarter'];
    private const BETWEEN = ['Waning gibbous', 'Waning crescent', 'Waxing crescent', 'Waxing gibbous'];

    /**
     * @param list<array{name:string,days:int,leap:int,festival:bool}> $months where leap is the length in leap years
     * @param list<string> $weekdays
     * @param array{every:int,except:int,unless:int} $leap 0 for a part that is not used
     * @param list<array{name:string,cycle:float,full:array{int,int,int}}> $moons
     */
    private function __construct(public readonly array $months, public readonly array $weekdays, public readonly int $firstWeekday,
        public readonly array $leap, public readonly array $moons, public readonly string $suffix)
    {
    }

    /** @throws NoteException that explains what is wrong */
    public static function create(array $in): self
    {
        $months = [];
        foreach (self::rows($in['months'] ?? null, 60, 'months') as $m) {
            $name = self::text($m['name'] ?? '');
            $days = self::int($m['days'] ?? 0, 0, 1000, "Days in “{$name}”");
            $months[] = ['name' => $name !== '' ? $name : throw new NoteException('Every month needs a name.'), 'days' => $days,
                'leap' => self::int($m['leap'] ?? $days, 0, 1000, "Days in “{$name}” in leap years"), 'festival' => (bool) ($m['festival'] ?? false)];
        }
        if (!array_any($months, fn ($m) => !$m['festival'] && $m['days'] > 0 && $m['leap'] > 0)) {
            throw new NoteException('The calendar needs at least one ordinary month with days in it.');
        }
        $weekdays = array_values(array_filter(array_map(self::text(...), is_array($in['weekdays'] ?? null) ? $in['weekdays'] : []), fn ($d) => $d !== ''));
        if (count($weekdays) > 30) {
            throw new NoteException('A week can have at most 30 days.');
        }
        $leap = is_array($in['leap'] ?? null) ? $in['leap'] : [];
        $leap = ['every' => self::int($leap['every'] ?? 0, 0, 10_000, 'Years between leap years'), 'except' => self::int($leap['except'] ?? 0, 0, 10_000, 'The leap year exception'),
            'unless' => self::int($leap['unless'] ?? 0, 0, 10_000, 'The leap year exception')];
        $first = self::int($in['first_weekday'] ?? 1, 1, max(1, count($weekdays)), 'The first weekday');
        $c = new self($months, $weekdays, $first - 1, $leap, [], self::text($in['suffix'] ?? ''));
        $moons = [];
        foreach (self::rows($in['moons'] ?? null, 12, 'moons') as $m) {
            $name = self::text($m['name'] ?? '');
            $cycle = $m['cycle'] ?? null;
            if ($name === '') {
                throw new NoteException('Every moon needs a name.');
            }
            if (!is_numeric($cycle) || !is_finite((float) $cycle) || $cycle < 1 || $cycle > 100_000) {
                throw new NoteException("Write how many days “{$name}” takes from one full moon to the next, from 1 to 100000.");
            }
            $full = is_array($m['full'] ?? null) ? array_values($m['full']) : [1, 1, 1];
            if (count($full) !== 3 || !array_all($full, fn ($n) => is_int($n)) || !$c->valid($full)) {
                throw new NoteException("“{$name}” needs a day with a full moon that exists in this calendar.");
            }
            $moons[] = ['name' => $name, 'cycle' => (float) $cycle, 'full' => $full];
        }
        return new self($months, $weekdays, $first - 1, $leap, $moons, $c->suffix);
    }

    /** For the file. create() reads it back. */
    public function toArray(): array
    {
        return array_filter([
            'months' => array_map(fn ($m) => ['name' => $m['name'], 'days' => $m['days']] + ($m['leap'] !== $m['days'] ? ['leap' => $m['leap']] : []) + ($m['festival'] ? ['festival' => true] : []), $this->months),
            'weekdays' => $this->weekdays,
            'first_weekday' => $this->firstWeekday + 1,
            'leap' => array_filter($this->leap),
            'moons' => $this->moons,
            'suffix' => $this->suffix,
        ], fn ($v) => $v !== [] && $v !== '');
    }

    public static function preset(string $name): ?self
    {
        $months = fn (string $names, array $days): array => array_map(fn ($n, $d) => ['name' => $n, 'days' => $d], explode(' ', $names), $days);
        return match ($name) {
            'own' => self::create([
                'months' => array_replace($months('January February March April May June July August September October November December', [31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31]),
                    [1 => ['name' => 'February', 'days' => 28, 'leap' => 29]]),
                'weekdays' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
                'leap' => ['every' => 4, 'except' => 100, 'unless' => 400],
                'moons' => [['name' => 'The Moon', 'cycle' => 29.530588, 'full' => [2000, 1, 21]]],
            ]),
            'simple' => self::create([
                'months' => $months('First Second Third Fourth Fifth Sixth Seventh Eighth Ninth Tenth Eleventh Twelfth', array_fill(0, 12, 30)),
                'weekdays' => ['Firstday', 'Secondday', 'Thirdday', 'Fourthday', 'Fifthday', 'Sixthday'],
                'moons' => [['name' => 'The Moon', 'cycle' => 30, 'full' => [1, 1, 15]]],
            ]),
            'empty' => self::create(['months' => [['name' => 'First month', 'days' => 30]]]),
            default => null,
        };
    }

    // ---- Dates ---------------------------------------------------------

    public function isLeap(int $year): bool
    {
        ['every' => $e, 'except' => $x, 'unless' => $u] = $this->leap;
        return $e > 0 && $year % $e === 0 && !($x > 0 && $year % $x === 0 && !($u > 0 && $year % $u === 0));
    }

    public function daysIn(int $year, int $month): int
    {
        return $this->months[$month - 1][$this->isLeap($year) ? 'leap' : 'days'];
    }

    public function valid(array $date): bool
    {
        [$y, $m, $d] = $date;
        return abs($y) <= self::MAX_YEAR && isset($this->months[$m - 1]) && $d >= 1 && $d <= $this->daysIn($y, $m);
    }

    /** Days since the first day of year 1. */
    public function number(array $date): int
    {
        return $this->count($date, false);
    }

    /** @return array{int,int,int} */
    public function date(int $number): array
    {
        $average = max(1, $this->count([2, 1, 1], false));
        $year = (int) floor($number / $average) + 1;
        // A guess from one year's length, and then steps in the size of what is still missing.
        while (($off = $number - $this->count([$year, 1, 1], false)) < 0 || $number >= $this->count([$year + 1, 1, 1], false)) {
            $year += $off < 0 ? min(-1, intdiv($off, $average * 2)) : max(1, intdiv($off, $average * 2));
        }
        for ($month = 1; $off >= $this->daysIn($year, $month); $month++) {
            $off -= $this->daysIn($year, $month);
        }
        return [$year, $month, $off + 1];
    }

    /** @throws NoteException when the result is outside the years a calendar covers */
    public function add(array $date, int $days): array
    {
        $new = abs($days) <= 100_000_000 ? $this->date($this->number($date) + $days) : [self::MAX_YEAR + 1, 1, 1];
        return $this->valid($new) ? $new : throw new NoteException('That date is too far away.');
    }

    /** 0 for the first day of the week, or null for festival days and calendars without weeks. */
    public function weekday(array $date): ?int
    {
        if (!$this->weekdays || $this->months[$date[1] - 1]['festival']) {
            return null;
        }
        $n = count($this->weekdays);
        return ((($this->firstWeekday + $this->count($date, true)) % $n) + $n) % $n;
    }

    /**
     * The days of the week a date is in, with the festival days that fall among them. Without weekdays, up to ten days of the month.
     *
     * @return list<array{int,int,int}> at most 30 days
     */
    public function week(array $date): array
    {
        $n = $this->number($date);
        if (!$this->weekdays) {
            $first = $date[2] - ($date[2] - 1) % 10;
            return array_map(fn ($d) => [$date[0], $date[1], $d], range($first, min($first + 9, $this->daysIn($date[0], $date[1]))));
        }
        $days = [$date];
        for ($i = $n - 1; $this->weekday($days[0]) !== 0 && count($days) < 30 && $this->valid($d = $this->date($i)); $i--) {
            array_unshift($days, $d);
        }
        for ($i = $n + 1; count($days) < 30 && $this->valid($d = $this->date($i)) && $this->weekday($d) !== 0; $i++) {
            $days[] = $d;
        }
        return $days;
    }

    public function format(array $date, bool $weekday = false): string
    {
        $day = $weekday ? $this->weekday($date) : null;
        return ($day !== null ? $this->weekdays[$day] . ', ' : '') . $this->dayAndMonth($date) . ' ' . $this->year($date[0]);
    }

    /** Says the month and the year only once if they are the same. */
    public function formatRange(array $from, array $to): string
    {
        return match (true) {
            $from === $to => $this->format($from, true),
            $from[0] !== $to[0] => $this->format($from) . ' – ' . $this->format($to),
            $from[1] !== $to[1] => $this->dayAndMonth($from) . ' – ' . $this->format($to),
            default => "$from[2]–" . $this->format($to),
        };
    }

    private function dayAndMonth(array $date): string
    {
        $month = $this->months[$date[1] - 1];
        return ($month['festival'] && max($month['days'], $month['leap']) === 1 ? '' : "$date[2] ") . $month['name'];
    }

    public function year(int $year): string
    {
        return trim("$year $this->suffix");
    }

    /**
     * What each moon looks like on a day.
     *
     * @return list<array{name:string,phase:string,mark:string}> mark is full, last, new or first on the day that phase falls, else ''
     */
    public function moons(array $date): array
    {
        return array_map(function (array $moon) use ($date): array {
            $since = $this->number($date) - $this->number($moon['full']);
            // Quarters of the cycle since that full moon. Rounding keeps whole quarters whole.
            $from = round($since * 4 / $moon['cycle'], 6);
            $next = (int) ceil($from);
            if ($next < round(($since + 1) * 4 / $moon['cycle'], 6)) {
                $i = (($next % 4) + 4) % 4;
                return ['name' => $moon['name'], 'phase' => self::PHASES[$i], 'mark' => ['full', 'last', 'new', 'first'][$i]];
            }
            return ['name' => $moon['name'], 'phase' => self::BETWEEN[(((int) floor($from) % 4) + 4) % 4], 'mark' => ''];
        }, $this->moons);
    }

    // ---- The month view ------------------------------------------------

    /**
     * The ordinary month to show for a date, with the festival days around it. Festival days belong to the month before them.
     *
     * @return array{month:int,before:list<int>,after:list<int>} all as month numbers
     */
    public function page(int $year, int $month): array
    {
        $pages = $this->pages($year);
        $at = 0;
        foreach ($pages as $i => $m) {
            if ($m <= $month) {
                $at = $i;
            }
        }
        $festivals = fn (int $from, int $to): array => array_values(array_filter($from < $to ? range($from, $to - 1) : [], fn ($m) => $this->daysIn($year, $m) > 0));
        return ['month' => $pages[$at], 'before' => $at === 0 ? $festivals(1, $pages[0]) : [], 'after' => $festivals($pages[$at] + 1, $pages[$at + 1] ?? count($this->months) + 1)];
    }

    /** @return ?array{int,int} year and month of the page before (-1) or after (1) */
    public function turn(int $year, int $month, int $by): ?array
    {
        $pages = $this->pages($year);
        $at = array_search($month, $pages, true) + $by;
        if (isset($pages[$at])) {
            return [$year, $pages[$at]];
        }
        return abs($year + $by) > self::MAX_YEAR ? null : [$year + $by, $by > 0 ? $this->pages($year + 1)[0] : array_last($this->pages($year - 1))];
    }

    /** @return list<int> the ordinary months that have days that year */
    private function pages(int $year): array
    {
        return array_values(array_filter(range(1, count($this->months)), fn ($m) => !$this->months[$m - 1]['festival'] && $this->daysIn($year, $m) > 0));
    }

    // --------------------------------------------------------------------

    /** Days from the first day of year 1 to a date, with or without festival days. */
    private function count(array $date, bool $weekOnly): int
    {
        [$y, $m, $d] = $date;
        $months = $weekOnly ? array_filter($this->months, fn ($x) => !$x['festival']) : $this->months;
        $normal = array_sum(array_column($months, 'days'));
        $extra = array_sum(array_column($months, 'leap')) - $normal;
        $before = array_filter($months, fn ($i) => $i < $m - 1, ARRAY_FILTER_USE_KEY);
        return $normal * ($y - 1) + $extra * $this->leapYearsUpTo($y - 1) + array_sum(array_column($before, $this->isLeap($y) ? 'leap' : 'days')) + $d - 1;
    }

    /** Leap years from year 1 up to and including $year. Negative when counting back from year 0. */
    private function leapYearsUpTo(int $year): int
    {
        ['every' => $e, 'except' => $x, 'unless' => $u] = $this->leap;
        if ($e === 0) {
            return 0;
        }
        $lcm = function (int $a, int $b): int {
            for ($p = $a, $q = $b; $q !== 0; [$p, $q] = [$q, $p % $q]);
            return intdiv($a, $p) * $b;
        };
        $multiples = fn (int $of): int => (int) floor($year / $of);
        $ex = $x > 0 ? $lcm($e, $x) : 0;
        return $multiples($e) - ($ex ? $multiples($ex) : 0) + ($ex && $u > 0 ? $multiples($lcm($ex, $u)) : 0);
    }

    private static function rows(mixed $v, int $max, string $what): array
    {
        $v = array_values(array_filter(is_array($v) ? $v : [], 'is_array'));
        return count($v) <= $max ? $v : throw new NoteException("A calendar can have at most $max $what.");
    }

    private static function text(mixed $v): string
    {
        return is_scalar($v) ? mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $v) ?? ''), 0, 60) : '';
    }

    private static function int(mixed $v, int $min, int $max, string $what): int
    {
        $v = is_int($v) ? $v : filter_var(is_scalar($v) ? trim((string) $v) : '', FILTER_VALIDATE_INT);
        return $v !== false && $v >= $min && $v <= $max ? $v : throw new NoteException("$what must be a whole number from $min to $max.");
    }
}
