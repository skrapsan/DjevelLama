<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Notes\{CampaignDate, Document, Fields, Hints, NoteDate, NoteException, Pins, Reveals, Secrets, Viewer, WikiLinks};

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
     * @return array{open:array,hidden:array,rest:array<string,array<string,string>>} groups by system, and for game masters the
     *     values no field here is for, by the name of the system
     */
    private function stats(array $c, Viewer $v, array $note, Document $doc, callable $resolver, array $reveals): array
    {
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
                        'fields' => array_map(fn ($x) => $this->value($x, $resolver), $fields)];
                }
            }
            if ($left && $v->seesAll) {
                $out['rest'][$sets[$id]['name'] ?? $id] = array_map(fn ($x) => $this->value($x, $resolver), $left);
            }
        }
        return $out;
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

    /** Players see links to hidden or missing notes as plain text, so the two look the same. */
    private function resolver(array $c, Viewer $v): callable
    {
        $names = $this->app->notes->names($c);
        return function (string $name) use ($c, $v, $names): ?array {
            $hit = $names[WikiLinks::key($name)] ?? null;
            if ($hit !== null && $v->canSee($hit['uid'])) {
                return [App::$base . note_path($c, $hit), 'wikilink'];
            }
            return $v->seesAll ? [App::$base . "/{$c['path']}/new?title=" . rawurlencode($name), 'wikilink missing'] : null;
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
                'url' => $hit !== null ? App::$base . note_path($c, $hit) : ($p['note'] !== '' ? "$base/new?title=" . rawurlencode($p['note']) : ''),
                'choice' => $hit['uid'] ?? ($p['note'] !== '' ? 'keep' : ''),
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
        return $c['can_edit'] ? $this->app->reveals->notes($c) : [];
    }
}
