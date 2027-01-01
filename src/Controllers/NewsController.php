<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\Redirect;
use DjevelLama\Notes\{Document, Hints, NoteException, Secrets, Viewer};

/** What is new to someone in a campaign since they last marked everything as read. */
final class NewsController extends Controller
{
    use ShowsNotes;

    private const MOST = 40;

    public function read(string $slug): void
    {
        $c = $this->campaign($slug);
        $until = min(time(), (int) App::post('until'));
        $this->app->db->run('UPDATE {members} SET news_since = GREATEST(news_since, ?) WHERE campaign_id = ? AND user_id = ?', [gmdate('Y-m-d H:i:s', max(0, $until)), $c['id'], $this->app->auth->user()['id']]);
        throw new Redirect("/$slug");
    }

    /**
     * Everything is judged by what the person can see now. Something hidden again is not news, and a change in a hidden part is never hinted at.
     *
     * @return array{items:list<array{icon:string,title:string,url:string,what:string}>,more:bool,until:int}
     */
    public function news(array $c): array
    {
        $until = time();
        if ($c['view_as'] !== null) {
            return ['items' => [], 'more' => false, 'until' => $until];
        }
        $me = (int) $this->app->auth->user()['id'];
        $since = (string) $this->app->db->value('SELECT news_since FROM {members} WHERE campaign_id = ? AND user_id = ?', [$c['id'], $me]);
        $items = [];
        $places = [$c, ...array_map(fn ($l) => ['campaign' => $c] + $l, $c['libraries'])];
        $commented = [];
        foreach ($this->app->db->all('SELECT x.note_uid, u.username FROM {comments} x JOIN {users} u ON u.id = x.user_id WHERE x.campaign_id = ? AND x.user_id <> ? AND x.created_at >= ? ORDER BY x.id', [$c['id'], $me, $since]) as $x) {
            $commented[$x['note_uid']][] = $x['username'];
        }
        $revealed = $c['viewer']->seesAll ? [] : $this->revealed($c, $me, $since);
        foreach ($places as $place) {
            foreach ($this->app->notes->visible($place, $place['viewer'], null, 'recent') as $n) {
                $what = [];
                $keys = $revealed[$n['uid']] ?? [];
                if (in_array('', $keys, true)) {
                    $what[] = 'Revealed to you';
                } elseif (!$place['viewer']->seesAll && ($keys || $n['updated_at'] >= $since) && count($items) < self::MOST) {
                    $what = $this->inside($place, $n, $keys, $since);
                }
                if ($who = $commented[$n['uid']] ?? []) {
                    $what[] = (count($who) === 1 ? 'A new comment by ' : count($who) . ' new comments by ') . implode(', ', array_unique($who));
                }
                if ($what) {
                    $items[] = ['icon' => $n['type'], 'title' => $n['title'], 'url' => "/{$place['path']}/note/{$n['uid']}" . ($who && count($what) === 1 ? '#comments' : ''), 'what' => implode('. ', $what)];
                }
            }
        }
        foreach ($this->app->journal->readable($c, $me, 'AND j.user_id <> ? AND j.shared_at >= ?', [$me, $since]) as $j) {
            $items[] = ['icon' => 'journal', 'title' => $j['title'], 'url' => "/{$c['path']}/journal/{$j['uid']}", 'what' => "Journal entry by {$j['username']}"];
        }
        return ['items' => array_slice($items, 0, self::MOST), 'more' => count($items) > self::MOST, 'until' => $until];
    }

    /** @return array<string,list<string>> note uid => what in it was revealed to the user or made public, '' being the note itself */
    private function revealed(array $c, int $userId, string $since): array
    {
        $out = [];
        // Someone with a role other than player only sees what the whole party knows.
        foreach ($this->app->db->all('SELECT note_uid, secret_key FROM {reveals} WHERE campaign_id = ? AND user_id IN (0, ?) AND created_at >= ?
            UNION SELECT p.note_uid, p.secret_key FROM {public_reveals} p JOIN {notes} n ON n.uid = p.note_uid WHERE n.world_id = ? AND p.campaign_id IN (0, ?) AND p.created_at >= ?',
            [$c['id'], $c['role'] === 'player' ? $userId : 0, $since, $c['world_id'], $c['id'], $since]) as $r) {
            $out[$r['note_uid']][] = $r['secret_key'];
        }
        return $out;
    }

    /** What is new inside a note the person knew. @param list<string> $keys */
    private function inside(array $c, array $note, array $keys, string $since): array
    {
        try {
            [$doc] = $this->app->notes->read($c, $note);
            $v = $c['viewer'];
            $open = $keys ? $this->openKeys($c, $v, $note, $doc) : [];
            if (array_intersect($keys, $open)) {
                return ['More of it revealed to you'];
            }
            // The first version that was kept since then is how the note was at that time.
            $then = array_find(array_reverse($this->app->notes->revisions($c, $note)), fn ($r) => $r['time']->format('Y-m-d H:i:s') >= $since);
            $old = $then ? $this->app->notes->revision($c, $note, $then['id']) : null;
            return $old && $this->seen($c, $v, $note, $old) !== $this->seen($c, $v, $note, $doc) ? ['Changed'] : [];
        } catch (NoteException) {
            return [];
        }
    }

    /** The keys of the passages, statistics and pins that the person really sees in the note. */
    private function openKeys(array $c, Viewer $v, array $note, Document $doc): array
    {
        $open = [];
        Secrets::walk(Secrets::parse($doc->body), function (array $node) use ($v, $note, &$open): void {
            if (isset($node['key']) && $v->canSee($note['uid'], $node['path'])) {
                $open[] = $node['key'];
            }
        });
        foreach ($this->stats($c, $v, $note, $doc, fn () => null, [])['hidden'] as $groups) {
            array_push($open, ...array_column($groups, 'key'));
        }
        return $note['type'] === 'map' ? [...$open, ...array_map(strval(...), array_keys($this->map($c, $v, $note['uid'], $doc, [])['pins'] ?? []))] : $open;
    }

    /** Everything in a version of a note that the person can see now, to compare it with another version. */
    private function seen(array $c, Viewer $v, array $note, Document $doc): string
    {
        $text = '';
        $add = function (array $nodes) use (&$add, &$text, $v, $note): void {
            foreach ($nodes as $node) {
                if (isset($node['text'])) {
                    $text .= Hints::strip($node['text']) . "\n";
                } elseif ($v->canSee($note['uid'], $node['path'])) {
                    $text .= Hints::strip($node['title']) . "\n";
                    $add($node['children']);
                }
            }
        };
        $add(Secrets::parse($doc->body));
        $stats = array_intersect_key($this->stats($c, $v, $note, $doc, fn () => null, []), ['open' => 1, 'hidden' => 1]);
        return json_encode([$doc->meta['title'] ?? '', $doc->meta['image'] ?? '', $doc->list('tags'), $doc->shownProperties(), $stats, trim(preg_replace('/\s+/u', ' ', $text) ?? $text)], JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }
}
