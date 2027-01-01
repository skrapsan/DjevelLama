<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

/**
 * The turn order of a running fight. What players get comes only from order(), which leaves out health, conditions and
 * initiative, and those they should not know about.
 */
final class Fight
{
    public const SEE = ['auto' => 'If revealed', 'name' => 'This name', 'hidden' => 'Nothing'];
    private const MOST = 100;
    private const ROW = ['id' => '', 'name' => '', 'kind' => '', 'uid' => '', 'library' => 0, 'title' => '', 'n' => 0, 'user' => 0, 'bonus' => 0.0,
        'init' => null, 'health' => null, 'max' => null, 'conditions' => '', 'see' => 'auto', 'out' => false];

    /**
     * @param int $round 0 until it begins
     * @param string $turn the id of the one whose turn it is
     * @param list<array> $rows in turn order, with the fields of ROW
     * @param array{uid:string,library:int,title:string} $from the encounter
     */
    public function __construct(public int $round = 0, public string $turn = '', public array $rows = [], private int $last = 0, public array $from = ['uid' => '', 'library' => 0, 'title' => ''])
    {
    }

    public static function fromJson(string $json): self
    {
        $s = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        return new self($s['round'], $s['turn'], array_map(fn ($r) => $r + self::ROW, $s['rows']), $s['last'], $s['from']);
    }

    public function toJson(): string
    {
        return json_encode(['round' => $this->round, 'turn' => $this->turn, 'rows' => $this->rows, 'last' => $this->last, 'from' => $this->from], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    /** Adds one or more of the same kind, last in the order. @param array $row any of ROW, with at least a name */
    public function add(array $row, int $count = 1): void
    {
        if (count($this->rows) + $count > self::MOST) {
            throw new NoteException('A fight can have up to ' . self::MOST . ' in the turn order. Let one stand for a group.');
        }
        // Counts on from those of the same note that are here already.
        $same = array_filter($this->rows, fn ($r) => $r['user'] === 0 && ($row['uid'] ?? '') !== '' && $r['uid'] === $row['uid']);
        $n = $same ? max(1, ...array_column($same, 'n')) : 0;
        $kind = 'k' . ($this->last + 1);
        for ($i = 1; $i <= $count; $i++) {
            $number = $count > 1 || $n ? $n + $i : 0;
            $this->rows[] = ['id' => 'f' . ++$this->last, 'kind' => $kind, 'n' => $number, 'name' => $row['name'] . ($number ? " $number" : '')] + $row + self::ROW;
        }
    }

    /** Takes in what is written in the tracker. Nothing is changed if something in it is wrong. @param array<string,mixed> $in by id */
    public function write(array $in): void
    {
        $rows = [];
        $gone = [];
        foreach ($this->rows as $r) {
            $x = $in[$r['id']] ?? null;
            if (!is_array($x)) {
                $rows[] = $r;
                continue;
            }
            $text = fn (string $k): string => is_string($x[$k] ?? null) && mb_check_encoding($x[$k], 'UTF-8') ? trim(preg_replace('/\s+/u', ' ', $x[$k])) : '';
            if ($text('name') === '') {
                $gone[$r['id']] = true;
            }
            if (mb_strlen($text('name')) > 150 || mb_strlen($text('conditions')) > 200) {
                throw new NoteException("The name or the conditions of “{$r['name']}” are too long.");
            }
            $init = strtr($text('init'), [',' => '.', '−' => '-']);
            if (!preg_match('/^([+-]?\d{1,4}(\.\d{1,2})?)?$/D', $init)) {
                throw new NoteException("Write the initiative of “{$r['name']}” as a number, such as 14.");
            }
            $health = strtr($text('health'), ['−' => '-']);
            if (!preg_match('/^([+-]?)(\d{0,6})$/D', $health, $m) || ($m[1] !== '' && ($m[2] === '' || $r['health'] === null))) {
                throw new NoteException("Write the health of “{$r['name']}” as a number, such as 23. Once it has one, write -7 to take away 7 and +5 to add 5.");
            }
            $r['health'] = match (true) {
                $health === '' => null,
                $m[1] === '-' => max(0, $r['health'] - (int) $m[2]),
                $m[1] === '+' => $r['health'] + (int) $m[2],
                default => (int) $m[2],
            };
            $r['max'] ??= $r['health'];
            $rows[] = ['name' => $text('name'), 'init' => $init === '' ? null : (float) $init, 'conditions' => $text('conditions'),
                'see' => isset(self::SEE[$text('see')]) ? $text('see') : $r['see'], 'out' => $text('out') === '1'] + $r;
        }
        if (isset($gone[$this->turn])) {
            // The turn goes to the next one who stays.
            $this->step(1, $gone);
        }
        $this->rows = array_values(array_filter($rows, fn ($r) => !isset($gone[$r['id']])));
        if (!in_array($this->turn, array_column($this->rows, 'id'), true)) {
            $this->turn = '';
        }
    }

    /** Highest first. Those without a number go last, and equal ones keep their order. */
    public function sort(): void
    {
        usort($this->rows, fn ($a, $b) => ($b['init'] ?? -INF) <=> ($a['init'] ?? -INF));
    }

    /** One roll for each kind of opponent without a number. @param ?\Closure(): int $d20 */
    public function roll(?\Closure $d20 = null): void
    {
        $d20 ??= fn (): int => random_int(1, 20);
        $rolled = [];
        foreach ($this->rows as &$r) {
            if ($r['user'] === 0 && $r['init'] === null) {
                $r['init'] = ($rolled[$r['kind']] ??= (float) $d20()) + $r['bonus'];
            }
        }
    }

    public function move(string $id, int $by): void
    {
        $at = array_search($id, array_column($this->rows, 'id'), true);
        if ($at !== false && isset($this->rows[$at + $by])) {
            [$this->rows[$at], $this->rows[$at + $by]] = [$this->rows[$at + $by], $this->rows[$at]];
        }
    }

    public function begin(): void
    {
        if ($this->round === 0) {
            $this->sort();
            $this->turn = array_find($this->rows, fn ($r) => !$r['out'])['id'] ?? throw new NoteException('Add someone to the fight first.');
            $this->round = 1;
        }
    }

    /** Gives the turn to the next (1) or the previous (-1). @param array<string,true> $skip ids */
    public function step(int $by, array $skip = []): void
    {
        $count = count($this->rows);
        $at = array_search($this->turn, array_column($this->rows, 'id'), true);
        if ($at === false) {
            $at = $by > 0 ? -1 : $count;
        }
        $round = $this->round;
        for ($i = 0; $i < $count; $i++) {
            $at += $by;
            if ($at < 0 || $at >= $count) {
                $round += $by;
                $at = $at < 0 ? $count - 1 : 0;
            }
            if ($round < 1 && $this->round > 0) {
                return; // nothing comes before the first turn
            }
            if (!$this->rows[$at]['out'] && !isset($skip[$this->rows[$at]['id']])) {
                [$this->round, $this->turn] = [$round, $this->rows[$at]['id']];
                return;
            }
        }
    }

    /**
     * What players get. When someone they do not know about has the turn, the marker stays on the one before.
     *
     * @param \Closure(array): ?string $known the title of a row's note, if the viewer can see it
     * @return ?array{round:int,rows:list<array{name:string,uid:string,library:int,user:int,unknown:bool,now:bool}>} null before it begins
     */
    public function order(\Closure $known): ?array
    {
        if ($this->round === 0) {
            return null;
        }
        $rows = [];
        $now = null;
        $passed = false;
        foreach ($this->rows as $r) {
            if (!$r['out'] && $r['see'] !== 'hidden') {
                $title = $r['uid'] === '' ? null : $known($r);
                $name = $r['see'] === 'name' ? $r['name'] : ($title === null ? null : $title . ($r['n'] ? " {$r['n']}" : ''));
                if (!$passed) {
                    $now = count($rows);
                }
                $rows[] = ['name' => $name ?? 'Unknown', 'uid' => $title === null ? '' : $r['uid'], 'library' => $title === null ? 0 : $r['library'], 'user' => $r['user'], 'unknown' => $name === null, 'now' => false];
            }
            $passed = $passed || $r['id'] === $this->turn;
        }
        $round = $this->round;
        if ($now === null && $round > 1 && $rows) {
            $round--;
            $now = count($rows) - 1;
        }
        if ($now !== null && $passed) {
            $rows[$now]['now'] = true;
        }
        return ['round' => $round, 'rows' => $rows];
    }
}
