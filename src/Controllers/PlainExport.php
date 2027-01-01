<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\Zip;
use DjevelLama\Notes\{CampaignDate, Document, Hints, NoteException, PlainText, Secrets, Types, Viewer, WikiLinks, WorldFiles};
use Symfony\Component\Yaml\Yaml;

/**
 * Notes as plain Markdown, for other programs. With everything, hidden parts are in boxes that say so. Otherwise it holds only
 * what the whole party, or everyone, can see on the site, and nothing that tells there is more.
 */
final class PlainExport extends Controller
{
    use ShowsNotes;

    private Zip $zip;
    private array $parts;
    private bool $all;
    private bool $public;
    /** @var list<array> */
    private array $campaigns;
    private array $comments = [];
    private array $revealed = [];
    private array $problems = [];
    /** New names of pictures, for readers who do not know the real ones. */
    private array $pictures = [];

    /** @param string $see all, party or public */
    public function make(array $c, array $campaigns, array $libraries, array $parts, string $see): Zip
    {
        $this->zip = new Zip();
        $this->parts = $parts;
        $this->all = $see === 'all';
        $this->public = $see === 'public';
        if ($see === 'party') {
            // Exactly as if the game master chose to see the campaign as the whole party.
            $campaigns = [$c = $this->campaign($c['path'], 0)];
        } elseif ($this->public) {
            $quiet = fn (array $x): array => ['viewer' => Viewer::forPublic($this->app->db, (int) $x['id'], $this->app->fields->ruler($x)), 'can_edit' => false, 'can_reveal' => false, 'is_gm' => false, 'libraries' => []] + $x;
            $c = $quiet($c);
            $campaigns = array_map($quiet, $campaigns);
        }
        $this->campaigns = $campaigns;
        foreach ($this->public ? [] : $campaigns as $x) {
            $this->about($x);
        }
        if ($c['is_world'] || isset($parts['world'])) {
            $this->notes($c, null, '');
        }
        foreach ($campaigns as $x) {
            $folder = count($campaigns) > 1 || $c['is_world'] ? $this->free('Campaigns/' . WorldFiles::name($x['name']), '') . '/' : (isset($parts['world']) ? 'Campaign/' : '');
            $this->notes($x, (int) $x['id'], $folder);
            if (isset($parts['journal']) && !$this->public) {
                $this->journal($x, $folder . 'Journal/');
            }
        }
        $slugs = array_column($libraries, 'world_slug');
        foreach ($c['libraries'] as $l) {
            if (in_array($l['world_slug'], $slugs, true)) {
                $this->notes(['campaign' => $c] + $l, null, 'Rules/' . WorldFiles::name($l['name']) . '/');
            }
        }
        if ($this->problems) {
            $this->zip->add('Not included.txt', implode("\n", $this->problems) . "\n");
        }
        return $this->zip;
    }

    /**
     * For one person in the campaign: what they wrote, and what they can see. Everything goes through their own viewer.
     *
     * @param array<string,bool> $parts keys of ExportController::OWN
     */
    public function own(array $c, array $libraries, array $parts): Zip
    {
        $this->zip = new Zip();
        $this->parts = $parts;
        $this->all = $this->public = false;
        $this->campaigns = [$c];
        $me = (int) $this->app->auth->user()['id'];
        if (isset($parts['mine'])) {
            $this->journal($c, 'My journal/', 'AND j.user_id = ?', $me, true);
        }
        if (isset($parts['said'])) {
            $this->said($c, $me);
        }
        if (isset($parts['messages'])) {
            $this->messages($c, $me);
        }
        $this->about($c);
        if (isset($parts['notes']) || isset($parts['sessions'])) {
            $this->notes($c, null, '', !isset($parts['notes']));
            $this->notes($c, (int) $c['id'], '', !isset($parts['notes']));
        }
        if (isset($parts['journal'])) {
            $this->journal($c, 'Journal/', "AND j.user_id <> ? AND j.readers = 'party'", $me);
        }
        foreach ($libraries as $l) {
            $this->notes(['campaign' => $c] + $l, null, 'Rules/' . WorldFiles::name($l['name']) . '/');
        }
        if ($this->problems) {
            $this->zip->add('Not included.txt', implode("\n", $this->problems) . "\n");
        }
        return $this->zip->isEmpty() ? throw new NoteException('There is nothing to export in what you chose.') : $this->zip;
    }

    private function said(array $c, int $me): void
    {
        $titles = array_column($this->app->notes->visible($c, $c['viewer']), 'title', 'uid');
        foreach ($c['libraries'] as $l) {
            $titles += array_column($this->app->notes->visible(['campaign' => $c] + $l, $l['viewer']), 'title', 'uid');
        }
        $out = [];
        foreach ($this->app->db->all('SELECT note_uid, body, created_at FROM {comments} WHERE campaign_id = ? AND user_id = ? ORDER BY id', [$c['id'], $me]) as $x) {
            if (isset($titles[$x['note_uid']])) {
                $out[$x['note_uid']] ??= '## ' . PlainText::link($titles[$x['note_uid']]) . "\n";
                $out[$x['note_uid']] .= "\n" . substr($x['created_at'], 0, 16) . " UTC\n\n" . trim($x['body']) . "\n";
            }
        }
        if ($out) {
            $this->zip->add('My comments.md', implode("\n", $out));
        }
    }

    private function messages(array $c, int $me): void
    {
        $clean = $this->cleaner($c, false);
        $out = array_map(fn ($x) => "**{$x['username']}**, " . substr($x['created_at'], 0, 16) . " UTC\n\n" . trim((int) $x['user_id'] === $me ? $x['body'] : $clean($x['body'])) . "\n", $this->app->talk->messages($c, $me));
        if ($out) {
            $this->zip->add('My messages.md', implode("\n", $out));
        }
    }

    /** Looks up comments, and for game masters who sees what. */
    private function about(array $c): void
    {
        $at = count($this->campaigns) > 1 ? " in {$c['name']}" : '';
        if (isset($this->parts['comments'])) {
            foreach ($this->app->db->all('SELECT x.note_uid, x.body, x.created_at, u.username FROM {comments} x JOIN {users} u ON u.id = x.user_id WHERE x.campaign_id = ? ORDER BY x.id', [$c['id']]) as $x) {
                $this->comments[$x['note_uid']]["Comments$at"][] = $x;
            }
        }
        if (!$this->all) {
            return;
        }
        $names = [0 => 'the whole party'] + array_column($c['members'], 'username', 'id');
        foreach ($this->app->db->all('SELECT * FROM {reveals} WHERE campaign_id = ? ORDER BY user_id', [$c['id']]) as $r) {
            $this->revealed["{$r['note_uid']}|{$r['secret_key']}"][] = ($names[$r['user_id']] ?? 'a former player') . $at;
        }
    }

    private function notes(array $c, ?int $campaignId, string $folder, bool $onlySessions = false): void
    {
        $this->app->worldFiles->locked($c, function () use ($c, $campaignId, $folder, $onlySessions): void {
            if ($this->all) {
                foreach ($this->app->db->all('SELECT p.* FROM {public_reveals} p JOIN {notes} n ON n.uid = p.note_uid AND COALESCE(n.campaign_id, 0) = p.campaign_id WHERE n.world_id = ? AND n.campaign_id <=> ?', [$c['world_id'], $campaignId]) as $r) {
                    $this->revealed["{$r['note_uid']}|{$r['secret_key']}"] = ['everyone'];
                }
            }
            $notes = array_filter(ExportController::notes($this->app, (int) $c['world_id'], $campaignId, isset($this->parts['sessions'])), fn ($n) => $c['viewer']->canSee($n['uid']) && (!$onlySessions || $n['type'] === 'session'));
            $titles = array_column($this->app->notes->visible($c, $c['viewer']), 'title', 'uid');
            foreach ($notes as $n) {
                // Folders and file names made by hand could tell something, so the names come from what readers see.
                $name = $this->free($folder . Types::folder($n['type']) . '/' . WorldFiles::name($n['title']), '.md');
                try {
                    $this->zip->add($name, $this->note($c, $n, $titles));
                } catch (NoteException $e) {
                    $this->problems[] = "$name: " . ($this->all ? $e->getMessage() : 'This note cannot be read right now.');
                }
            }
            if ($this->all && isset($this->parts['pictures'])) {
                foreach ($this->app->images->all($c) as $i) {
                    if (($i['campaign_id'] === null ? null : (int) $i['campaign_id']) === $campaignId) {
                        $this->picture($c, $i);
                    }
                }
            }
        });
    }

    private function note(array $c, array $n, array $titles): string
    {
        $v = $c['viewer'];
        [$doc] = $this->app->notes->read($c, $n);
        $clean = $this->cleaner($c);
        $words = $this->cleaner($c, false);
        $meta = ['title' => $n['title'], 'type' => Types::singular($n['type'])];
        if ($this->all) {
            $meta += ['aliases' => $doc->list('aliases'), 'visible_to' => $c['is_library'] && in_array($n['type'], $c['open_types'] ?? [], true) ? 'the whole party' : $this->seenBy($n['uid'], '')];
        }
        $meta['tags'] = $doc->list('tags');
        $parent = $titles[(string) $n['parent_uid']] ?? null;
        $meta['parent'] = $parent === null ? '' : PlainText::link($parent);
        $when = $this->when($c, $doc);
        $meta['date'] = $when['text'] ?? '';
        $played = $n['type'] === 'session' && !$this->public ? NoteController::realDate($doc->meta['played'] ?? '') : null;
        $meta['played'] = $played?->format('Y-m-d') ?? '';
        $meta = array_filter($meta, fn ($x) => $x !== '' && $x !== []);
        foreach ($this->all ? $doc->properties() : $doc->shownProperties() as $k => $value) {
            $meta += [$k => $clean($value)];
        }

        $stats = $this->stats($c, $v, $n, $doc, fn () => null, [], $words);
        $out = [$this->top($c, $n, $doc), $this->fields($stats['open']), $this->body(Secrets::parse($doc->body), $c, $n['uid'], $clean)];
        foreach ($stats['hidden'] as $system => $groups) {
            foreach ($groups as $g) {
                $text = $this->fields([$system => [$g]], false);
                $out[] = $this->all ? PlainText::box('secret', "$system: {$g['name']}" . $this->mark($n['uid'], $g['key']), $text) : "## $system: {$g['name']}\n\n$text";
            }
        }
        foreach ($stats['rest'] as $system => $fields) {
            $out[] = $this->fields([$system => [['name' => 'Not in use', 'fields' => $fields]]]);
        }
        foreach ($this->public ? [] : $this->comments[$n['uid']] ?? [] as $heading => $list) {
            $out[] = "## $heading\n\n" . implode("\n", array_map(fn ($x) => "**{$x['username']}**, " . substr($x['created_at'], 0, 16) . " UTC\n\n" . $words($x['body']) . "\n", $list));
        }
        return "---\n" . Yaml::dump($meta, 3, 2) . "---\n\n" . implode("\n\n", array_filter(array_map(fn ($x) => trim($x, "\n"), $out), 'strlen')) . "\n";
    }

    /** What the site shows above the text: a map with its pins, a calendar, or the opponents of an encounter. */
    private function top(array $c, array $n, Document $doc): string
    {
        $v = $c['viewer'];
        $find = $this->finder($c, $v);
        $link = function (string $name) use ($find): string {
            $title = $find(WikiLinks::key($name))['title'] ?? null;
            return $title === null ? ($this->all ? "[[$name]]" : '') : PlainText::link($title);
        };
        if ($n['type'] === 'map' && ($map = $this->map($c, $v, $n['uid'], $doc, [])) !== null) {
            $file = $this->pictureName($c, (string) $doc->meta['image']);
            $lines = array_map(function (string $id, array $p) use ($link, $n): string {
                $to = $p['note'] === '' ? '' : $link($p['note']);
                return '- ' . implode(': ', array_unique(array_filter([$p['label'], $to], 'strlen'))) . ($this->all && $p['hidden'] ? $this->mark($n['uid'], $id) : '');
            }, array_map(strval(...), array_keys($map['pins'])), $map['pins']);
            return ($file === null ? '' : "![[$file]]\n\n") . ($lines ? "## On the map\n\n" . implode("\n", $lines) : '');
        }
        if ($n['type'] === 'calendar' && ($cal = CampaignDate::calendar($doc)) !== null) {
            return "## Months\n\n" . implode("\n", array_map(fn ($m) => "- {$m['name']}: {$m['days']} " . ($m['days'] === 1 ? 'day' : 'days') . ($m['leap'] !== $m['days'] ? ", {$m['leap']} in leap years" : ''), $cal->months))
                . ($cal->weekdays ? "\n\n## Weekdays\n\n" . implode("\n", array_map(fn ($d) => "- $d", $cal->weekdays)) : '')
                . ($cal->moons ? "\n\n## Moons\n\n" . implode("\n", array_map(fn ($m) => "- {$m['name']}: {$m['cycle']} days", $cal->moons)) : '');
        }
        $foes = $this->opponents($c, $v, $doc);
        return $foes === null ? '' : PlainText::box('secret', 'Opponents (hidden)', implode("\n", array_map(fn ($r) => "- {$r['count']} × " . PlainText::link($r['name']), $foes['rows'])));
    }

    private function body(array $nodes, array $c, string $uid, callable $clean): string
    {
        $out = [];
        foreach ($nodes as $node) {
            if (isset($node['text'])) {
                $out[] = $clean($this->all ? $node['text'] : Hints::strip($node['text']));
            } elseif ($c['viewer']->canSee($uid, $node['path'])) {
                $inside = $this->body($node['children'], $c, $uid, $clean);
                $title = $this->all ? $node['title'] : Hints::strip($node['title']);
                $out[] = $this->all ? PlainText::box('secret', ($title ?: 'Secret') . $this->mark($uid, $node['key']), $inside) : PlainText::box('note', $title ?: 'Secret', $inside);
            }
        }
        return implode("\n\n", array_map(fn ($x) => trim($x, "\n"), $out));
    }

    private function fields(array $systems, bool $headings = true): string
    {
        $out = [];
        foreach ($systems as $system => $groups) {
            foreach ($groups as $g) {
                $out[] = ($headings ? "## $system: {$g['name']}\n\n" : '') . implode("\n", array_map(fn ($k, $x) => "- **$k:** $x", array_keys($g['fields']), $g['fields']));
            }
        }
        return implode("\n\n", $out);
    }

    private function seenBy(string $uid, string $key): string
    {
        return implode(', ', $this->revealed["$uid|$key"] ?? []) ?: 'game masters only';
    }

    private function mark(string $uid, string $key): string
    {
        $to = $this->revealed["$uid|$key"] ?? [];
        return $to ? ' (revealed to ' . implode(', ', $to) . ')' : ' (hidden)';
    }

    /**
     * With everything, the text stays as it was written.
     *
     * @param bool $pictures false where the site shows no pictures, since the writer may have guessed the name of a hidden one
     */
    private function cleaner(array $c, bool $pictures = true): \Closure
    {
        if ($this->all) {
            return fn (string $text): string => $text;
        }
        $find = $this->finder($c, $c['viewer']);
        return fn (string $text): string => PlainText::clean($text, fn ($name) => $find(WikiLinks::key($name))['title'] ?? null, fn ($name) => $pictures ? $this->pictureName($c, $name) : null);
    }

    /** What a picture is called in the file, which then gets it. Null leaves it out. */
    private function pictureName(array $c, string $name): ?string
    {
        $i = $this->app->images->all($c)[WikiLinks::key($name)] ?? null;
        if ($this->all) {
            return $i['name'] ?? $name;
        }
        return $i === null || !isset($this->parts['pictures']) ? null : $this->picture($c, $i);
    }

    private function picture(array $c, array $i): ?string
    {
        if (!array_key_exists($i['uid'], $this->pictures)) {
            // For players, a file name can give away too much.
            $name = $this->all ? $i['name'] : 'Picture ' . (count($this->pictures) + 1) . '.' . strtolower(pathinfo($i['name'], PATHINFO_EXTENSION));
            $data = @file_get_contents($this->app->images->file($c, $i));
            if ($data === false) {
                $this->problems[] = "Pictures/$name: The file is missing from the server.";
                $name = null;
            } else {
                ['filename' => $base, 'extension' => $ext] = pathinfo($name);
                $this->zip->add($this->free("Pictures/$base", ".$ext"), $data);
            }
            $this->pictures[$i['uid']] = $name;
        }
        return $this->pictures[$i['uid']];
    }

    /** @param bool $own for the writer, who gets the text as they wrote it */
    private function journal(array $c, string $folder, string $which = "AND j.readers <> 'me'", ?int $writer = null, bool $own = false): void
    {
        $clean = $own ? fn (string $text): string => $text : $this->cleaner($c, false);
        foreach ($this->app->journal->readable($c, (int) $this->app->auth->user()['id'], $which, $writer === null ? [] : [$writer]) as $j) {
            $day = substr($j['created_at'], 0, 10);
            $name = $this->free($folder . "$day " . WorldFiles::name($j['title']), '.md');
            try {
                $body = $this->app->journal->read($c, $j)[0];
                $meta = ['title' => $j['title'], 'author' => $j['username'], 'written' => $day] + ($own ? ['visible_to' => ['me' => 'only me', 'gm' => 'me and the game masters', 'party' => 'everyone in the campaign'][$j['readers']]] : []) + ($this->all ? ['visible_to' => $j['readers'] === 'gm' ? 'the writer and the game masters' : 'everyone in the campaign'] : []);
                $this->zip->add($name, "---\n" . Yaml::dump($meta) . "---\n\n" . trim($clean($body)) . "\n");
            } catch (NoteException) {
                $this->problems[] = "$name: The file is missing from the server.";
            }
        }
    }

    /** A name nothing in the file has yet. */
    private function free(string $name, string $end): string
    {
        for ($i = 1, $try = $name . $end; $this->zip->has($try); $try = "$name " . ++$i . $end);
        return $try;
    }
}
