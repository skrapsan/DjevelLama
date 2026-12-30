<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

use DjevelLama\Db;

/** Places where other notes name a note without linking to it. Only for game masters, since it reads everything. */
final class Mentions
{
    /** How many notes to go through at a time, and how many mentions to show from each. */
    public const NOTES = 100;
    public const EACH = 10;

    /** Text that must stay as it is: code, links, web addresses, the lines around secrets and hints. */
    private const SKIP = '/^[ \t>]*(`{3,}|~{3,}).*?(?:^[ \t>]*\1[`~]*[ \t]*$|\z)|(?<!`)(`+)(?!`).+?(?<!`)\2(?!`)|!?\[\[[^\]\n]*\]\]'
        . '|!?\[(?:[^\[\]\n]|\[[^\[\]\n]*\])*\](?:\([^)\n]*\)|\[[^\]\n]*\]|:[^\n]*)|<[^<>\n]+>|\b(?:https?:\/\/|www\.)\S+|^[ \t>*+\-]*:{3,}[^\n]*|^[^\n]*\{\{[^{}\n]+\}\}[^\n]*/msui';

    public function __construct(private Db $db, private NoteStore $notes, private Markdown $markdown)
    {
    }

    /** The title and aliases that lead to this note when used as a link. */
    public function names(array $c, array $note, Document $doc): array
    {
        $known = $this->notes->names($c);
        return array_values(array_filter(array_unique([$note['title'], ...$doc->list('aliases')]), fn ($n) => mb_strlen($n) > 1
            && !preg_match('/[\[\]|#\n]/', $n) && ($known[WikiLinks::key($n)]['uid'] ?? null) === $note['uid']));
    }

    /**
     * Notes that mention one of the names, from a place in the list of those that may.
     *
     * @return array{found:list<array{note:array,hash:string,linked:bool,mentions:list<array>}>,next:?int}
     */
    public function find(array $c, array $note, array $names, int $from): array
    {
        if (!$names) {
            return ['found' => [], 'next' => null];
        }
        $like = array_map(fn ($n) => '%' . preg_replace('/\s+/u', '%', addcslashes($n, '\\%_')) . '%', $names);
        $keys = array_map(WikiLinks::key(...), $names);
        $marks = fn (array $x): string => implode(',', array_fill(0, count($x), '?'));
        $rows = $this->db->all('SELECT n.*, EXISTS (SELECT 1 FROM {note_links} l WHERE l.note_id = n.id AND l.target_key IN (' . $marks($keys) . ')) AS linked FROM {notes} n
            WHERE n.world_id = ? AND (n.campaign_id IS NULL OR n.campaign_id = ?) AND n.id <> ? AND EXISTS (SELECT 1 FROM {note_chunks} x WHERE x.note_id = n.id AND ('
            . implode(' OR ', array_fill(0, count($like), 'x.body LIKE ?')) . ')) ORDER BY n.title, n.id LIMIT ' . (self::NOTES + 1) . ' OFFSET ' . max(0, $from),
            [...$keys, $c['world_id'], $c['id'], $note['id'], ...$like]);
        $found = [];
        foreach (array_slice($rows, 0, self::NOTES) as $r) {
            try {
                [$doc, $hash] = $this->notes->read($c, $r);
            } catch (NoteException) {
                continue; // its own page explains what is wrong
            }
            if ($mentions = $this->in($doc, $names)) {
                $found[] = ['note' => $r, 'hash' => $hash, 'linked' => (bool) $r['linked'], 'mentions' => $mentions];
            }
        }
        return ['found' => $found, 'next' => count($rows) > self::NOTES ? $from + self::NOTES : null];
    }

    /**
     * Turns mentions into links, if the note has not changed since they were found.
     *
     * @param list<string> $ids
     * @return int how many
     */
    public function link(array $c, array $note, string $hash, array $names, array $ids): int
    {
        $count = 0;
        $this->notes->changeText($c, $note, $hash, function (Document $doc) use ($names, $ids, &$count): void {
            $chosen = array_filter($this->in($doc, $names), fn ($m) => in_array($m['id'], $ids, true));
            $count = count($chosen);
            $this->apply($doc, $chosen);
        });
        return $count;
    }

    /** @return list<array{id:string,property:?string,at:int,text:string,before:string,after:string,exact:bool}> in the order they are read */
    public function in(Document $doc, array $names): array
    {
        $found = $this->search($doc->body, $names, null, 'b');
        $i = 0;
        foreach ($doc->shownProperties() as $k => $v) {
            $i++;
            if (is_string(($doc->meta['properties'] ?? [])[$k] ?? null)) {
                array_push($found, ...$this->search($v, $names, (string) $k, "p$i"));
            }
        }
        // Whatever the text looks like, each place must become a link that works, and nothing else may change.
        [$before, $links] = $this->rendered($doc);
        $safe = function (array $mentions) use ($doc, $before, $links): bool {
            $try = new Document($doc->meta, $doc->body);
            $this->apply($try, $mentions);
            return $this->rendered($try) === [$before, $links + count($mentions)];
        };
        if ($found && !$safe($found)) {
            $found = array_values(array_filter($found, fn ($m) => $safe([$m])));
        }
        return array_slice($found, 0, self::EACH);
    }

    private function search(string $text, array $names, ?string $property, string $place): array
    {
        $open = preg_replace_callback(self::SKIP, fn ($m) => str_repeat("\0", strlen($m[0])), $text);
        usort($names, fn ($a, $b) => strlen($b) <=> strlen($a));
        $any = implode('|', array_map(fn ($n) => preg_replace('/\s+/u', '[ \t\x{A0}]+', preg_quote($n, '/')), $names));
        if ($open === null || !preg_match_all("/(?<![\\p{L}\\p{N}_])(?:$any)(?![\\p{L}\\p{N}_])/iu", $open, $all, PREG_OFFSET_CAPTURE)) {
            return [];
        }
        $keys = array_map(WikiLinks::key(...), $names);
        $found = [];
        foreach ($all[0] as [$words, $at]) {
            if (!in_array(WikiLinks::key($words), $keys, true)) {
                continue;
            }
            $start = (int) strrpos("\n" . substr($text, 0, $at), "\n");
            $end = $at + strlen($words);
            $before = self::plain(preg_replace('/^[\s>]*(?:#{1,6} |[-*+] |\d+[.)] )?/u', '', substr($text, $start, $at - $start)) ?? '');
            $after = self::plain(substr($text, $end, strcspn($text, "\r\n", $end)));
            $found[] = ['id' => "$place-$at", 'property' => $property, 'at' => $at, 'text' => $words, 'exact' => in_array($words, $names, true),
                'before' => mb_strlen($before) > 90 ? '…' . mb_substr($before, -90) : ltrim($before), 'after' => mb_strlen($after) > 90 ? mb_substr($after, 0, 90) . '…' : rtrim($after)];
        }
        return $found;
    }

    private static function plain(string $text): string
    {
        return preg_replace(['/!?\[\[(?:[^\[\]|]*\|)*([^\[\]|]*)\]\]/u', '/\*\*|__|`/'], ['$1', ''], $text) ?? '';
    }

    private function apply(Document $doc, array $mentions): void
    {
        foreach (array_reverse($mentions) as $m) {
            $link = fn (string $s): string => substr_replace($s, "[[{$m['text']}]]", $m['at'], strlen($m['text']));
            if ($m['property'] === null) {
                $doc->body = $link($doc->body);
            } else {
                $doc->meta['properties'][$m['property']] = $link($doc->meta['properties'][$m['property']]);
            }
        }
    }

    /** @return array{string,int} the note as readers see it, with links to notes as plain text, and how many such links there were */
    private function rendered(Document $doc): array
    {
        $out = [];
        $links = 0;
        $plain = function (string $s) use (&$links): string {
            $html = $this->markdown->html($s, static fn (): array => ['#', 'mention-check']);
            $text = (string) preg_replace('#<a class="mention-check" href="\#">(.*?)</a>#s', '$1', $html, count: $n);
            $links += $n;
            return $text;
        };
        Secrets::walk(Secrets::parse($doc->body), function (array $node, string $path) use (&$out, $plain): void {
            $out[] = "$path " . (isset($node['text']) ? $plain(Hints::strip($node['text'])) : $node['title']);
        });
        foreach ($doc->shownProperties() as $v) {
            $out[] = $plain($v);
        }
        return [implode("\n", $out), $links];
    }
}
