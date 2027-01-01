<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Notes\{CampaignDate, Document, Encounter, Fields, Hints, NoteDate, NoteException, Pins, Reveals, Secrets, Viewer, WikiLinks};

/** Turns the text of notes into HTML with only what the viewer may see. */
trait ShowsNotes
{
    /** @return array<string,string> HTML by name */
    private function properties(Document $doc, callable $resolver, callable $pictures): array
    {
        return array_map(fn ($v) => $this->inline($v, $resolver, $pictures), $doc->shownProperties());
    }

    /**
     * What this person may see in the fields of the game systems that count here. Groups with nothing in them are left out.
     *
     * @param ?callable $show turns a value into something else than HTML
     * @return array{open:array,hidden:array,rest:array<string,array<string,string>>} groups by system, and for game masters the
     *     values no field here is for, by the name of the system
     */
    private function stats(array $c, Viewer $v, array $note, Document $doc, callable $resolver, array $reveals, ?callable $show = null): array
    {
        $show ??= fn (string $x): string => $this->value($x, $resolver);
        $out = ['open' => [], 'hidden' => [], 'rest' => []];
        $sets = $this->app->fields->sets($c);
        $used = $this->app->fields->used($c);
        $values = $doc->stats();
        // In the order of the sets, and then those that no longer exist.
        foreach (array_unique([...$used, ...array_map('strval', array_keys($values))]) as $id) {
            $mine = array_filter($values[$id] ?? [], fn ($x) => !Hints::in($x));
            [$groups, $left] = Fields::arrange(in_array($id, $used, true) ? $sets[$id]['types'][$note['type']] ?? [] : [], $mine);
            foreach ($groups as $g) {
                $key = $g['open'] ? '' : Fields::groupKey($id, $note['type'], $g['name']);
                $fields = array_filter($g['fields'], fn ($x) => $x !== '');
                if ($fields && $v->canSee($note['uid'], $key)) {
                    $out[$g['open'] ? 'open' : 'hidden'][$sets[$id]['name']][] = ['name' => $g['name'], 'key' => $key, 'to' => $reveals[$key] ?? [],
                        'fields' => array_map($show, $fields)];
                }
            }
            if ($left && $v->seesAll) {
                $out['rest'][$sets[$id]['name'] ?? $id] = array_map($show, $left);
            }
        }
        return $out;
    }

    /**
     * The opponents of an encounter, with the fields their game systems add up. Only for game masters.
     *
     * @return ?array{rows:list<array{name:string,count:int,note:?array,place:array,url:string,numbers:array<string,float>}>,columns:array<string,array{name:string,system:string,total:float,without:int}>}
     */
    private function opponents(array $c, Viewer $v, Document $doc): ?array
    {
        if (!$v->seesAll || ($doc->meta['type'] ?? '') !== 'encounter' || !($foes = Encounter::read($doc->meta))) {
            return null;
        }
        $find = $this->finder($c, $v);
        $rows = array_map(function (array $o) use ($c, $find): array {
            $hit = $find(WikiLinks::key($o['note']));
            return ['name' => $hit['title'] ?? $o['note'], 'count' => $o['count'], 'note' => $hit, 'place' => $hit['place'] ?? $c, 'numbers' => [],
                'url' => $hit !== null ? App::$base . note_path($c, $hit) : ($c['can_edit'] ? App::$base . "/{$c['path']}/new?type=opponent&title=" . rawurlencode($o['note']) : '')];
        }, $foes);
        $numbers = $this->app->notes->numbers(array_values(array_unique(array_filter(array_map(fn ($r) => $r['note']['uid'] ?? '', $rows), 'strlen'))));
        $columns = [];
        foreach ($rows as &$r) {
            foreach ($r['note'] === null ? [] : $this->app->fields->used($r['place']) as $id) {
                $set = $this->app->fields->sets($r['place'])[$id];
                foreach ($set['totals'] as $field) {
                    $n = $numbers[$r['note']['uid']][Fields::fieldKey($id, $r['note']['type'], $field)] ?? null;
                    if ($n !== null) {
                        $key = "$id|" . Fields::key($field);
                        $columns[$key] ??= ['name' => $field, 'system' => $set['name'], 'total' => 0.0, 'without' => 0];
                        $columns[$key]['total'] += $n * $r['count'];
                        $r['numbers'][$key] = $n;
                    }
                }
            }
        }
        unset($r);
        foreach ($columns as $key => &$column) {
            $column['without'] = array_sum(array_map(fn ($r) => isset($r['numbers'][$key]) ? 0 : $r['count'], $rows));
        }
        return ['rows' => $rows, 'columns' => $columns];
    }

    /** One line of text. A value such as "-" or "3." is not the start of a list. */
    private function value(string $text, callable $resolver): string
    {
        return $this->inline(preg_replace(['/^(\d*)([-+*#>.)])(?=\s|$)/', '/^(?=[-*_=\s]{2,}$)/'], ['$1\\\\$2', '\\\\'], trim($text)), $resolver);
    }

    private function inline(string $text, callable $resolver, ?callable $pictures = null): string
    {
        return preg_replace('#^<p>(.*)</p>\s*$#s', '$1', $this->app->markdown->html($text, $resolver, $pictures));
    }

    /**
     * Looks up a name in the campaign and its world first, and then in its rules libraries, starting with the one that is open. What the
     * viewer cannot see is passed over, so a hidden note never makes a link to a library disappear.
     *
     * @return \Closure(string): ?array the note's row, with the address of the library it is in as `at`
     */
    private function finder(array $c, Viewer $v): \Closure
    {
        $home = $c['campaign'] ?? $c;
        $libraries = $home['libraries'] ?? [];
        usort($libraries, fn ($a, $b) => ($b['path'] === $c['path']) <=> ($a['path'] === $c['path']));
        $places = [$home, ...$libraries];
        $names = [];
        return function (string $key) use ($c, $v, $places, &$names): ?array {
            foreach ($places as $i => $p) {
                $names[$i] ??= $this->app->notes->names($p);
                $hit = $names[$i][$key] ?? null;
                if ($hit !== null && ($v->seesAll || ($p['path'] === $c['path'] ? $v : $p['viewer'])->canSee($hit['uid']))) {
                    return $hit + ($p['path'] === $c['path'] ? [] : ['at' => $p['path'], 'place' => $p]);
                }
            }
            return null;
        };
    }

    /** Players see links to hidden or missing notes as plain text, so the two look the same. */
    private function resolver(array $c, Viewer $v): callable
    {
        $find = $this->finder($c, $v);
        return function (string $name) use ($c, $v, $find): ?array {
            $hit = $find(WikiLinks::key($name));
            if ($hit !== null) {
                return [App::$base . note_path($c, $hit), 'wikilink'];
            }
            return $v->seesAll && !isset($c['campaign']) ? [App::$base . "/{$c['path']}/new?title=" . rawurlencode($name), 'wikilink missing'] : null;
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
            // Players are not told who else can see it.
            $html .= '<section class="secret ' . ($v->seesAll ? Reveals::look($to) : 'is-revealed') . '"><header><h4>' . e(Hints::strip($node['title']) ?: 'Secret') . '</h4>';
            if ($v->seesAll && $reveals !== null) {
                $html .= $node['key'] === Secrets::UNKEYED ? '<span>Rebuild the index to be able to reveal this</span>'
                    : NoteController::revealControl($c, $uid, $node['key'], $to);
            }
            $html .= '</header>' . $this->renderNodes($node['children'], $c, $v, $uid, $resolver, $pictures, $reveals) . '</section>';
        }
        return $html;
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
        return ['text' => $fits ? $date->format($cal) : '', 'url' => note_path($c, $note) . ($fits ? "?year=$y&month=$m&day=$d#calendar" : ''), 'note' => $note,
            'also' => $fits ? $this->app->date->elsewhere($c, $c['viewer'], $note['uid'], $date->start, $date->end) : [],
            'closed' => $c['can_edit'] && !$c['is_world'] && empty($this->app->reveals->of($c, $note)[''])];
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
        $find = $this->finder($c, $v);
        $audiences = $this->audiences($c);
        $pins = [];
        foreach (Pins::read($doc->meta) as $id => $p) {
            $hit = $p['note'] === '' ? null : $find(WikiLinks::key($p['note']));
            if (($p['note'] !== '' && !$v->seesAll && $hit === null) || ($p['hidden'] && !$v->canSee($uid, $id))) {
                continue;
            }
            // Who is let in by the pin itself, and by its note. Null means there is no such barrier.
            $to = $p['hidden'] ? $reveals[$id] ?? [] : null;
            $noteTo = $p['note'] === '' ? null : ($hit === null ? [] : (isset($hit['place']) ? $this->audiences($hit['place']) : $audiences)[$hit['uid']] ?? []);
            $pins[$id] = $p + [
                'title' => $p['label'] !== '' ? $p['label'] : ($hit['title'] ?? $p['note']),
                'type' => $hit['type'] ?? '',
                'url' => $hit !== null ? App::$base . note_path($c, $hit) : ($p['note'] !== '' && !isset($c['campaign']) ? "$base/new?title=" . rawurlencode($p['note']) : ''),
                'choice' => isset($hit['at']) ? 'keep' : $hit['uid'] ?? ($p['note'] !== '' ? 'keep' : ''),
                'to' => $to,
                'note_hidden' => $noteTo === [] && !$c['is_world'],
                'state' => $c['is_world'] ? ($hit === null && $p['note'] !== '' ? 'is-missing' : ($to === null ? '' : Reveals::look($to))) : (!$v->seesAll || ($to === null && $noteTo === null) ? '' : ($hit === null && $p['note'] !== '' ? 'is-missing'
                    : self::narrowest($to, $noteTo))),
            ];
        }
        return ['src' => "$base/image/{$image['uid']}", 'width' => (int) $image['width'], 'height' => (int) $image['height'], 'pins' => $pins];
    }

    /** How it looks when someone must be let in by both of two lists. Null lets everyone in. */
    private static function narrowest(?array $a, ?array $b): string
    {
        [$a, $b] = [$a ?? [Reveals::EVERYONE], $b ?? [Reveals::EVERYONE]];
        if (!self::anyoneInBoth($a, $b)) {
            return Reveals::look([]);
        }
        $looks = [Reveals::look($a), Reveals::look($b)];
        return array_find(['is-revealed to-some', 'is-revealed to-party', 'is-revealed to-everyone'], fn ($l) => in_array($l, $looks, true));
    }

    /** Whether two lists of user ids overlap, where 0 stands for the whole party and -1 for everyone. */
    private static function anyoneInBoth(array $a, array $b): bool
    {
        return $a && $b && (min($a) <= 0 || min($b) <= 0 || array_intersect($a, $b));
    }

    /** @return array<string,list<int>> note uid => the users it is revealed to, 0 being the whole party. Only for game masters. */
    private function audiences(array $c): array
    {
        return $c['can_reveal'] ? $this->app->reveals->notes($c) : [];
    }
}
