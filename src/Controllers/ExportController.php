<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\{App, Zip};
use DjevelLama\Http\HttpError;
use DjevelLama\Notes\{Document, NoteException};

/**
 * Exports of a world, a library or a campaign, for those who can edit it, and of what is theirs for everyone in a campaign. Nothing may be in them that the person cannot open
 * on the site. The file for DjevelLama is described in docs/ARCHITECTURE.md.
 */
final class ExportController extends Controller
{
    public const FORMAT = 1;

    /** Parts that can be left out: [label, explanation, chosen from the start, also in plain Markdown, only for campaigns]. */
    public const PARTS = [
        'world' => ['Notes shared by the whole world', 'Without them, links from the campaign’s own notes to them lead nowhere.', true, true, true],
        'pictures' => ['Pictures', '', true, true, false],
        'sessions' => ['Sessions', '', true, true, false],
        'reveals' => ['What is revealed, and to whom', 'Holds the usernames and roles of everyone in the campaign.', true, false, false],
        'journal' => ['Journal entries', 'Those you can read. Entries for “Only me” are never included. You find your own under Journal.', true, true, false],
        'comments' => ['Comments', '', true, true, false],
        'todo' => ['The to-do list the game masters share', 'Your own list is never included.', true, false, false],
        'history' => ['Earlier versions of notes', 'Can make the file much larger.', false, false, false],
    ];

    public function form(string $slug, string $error = ''): void
    {
        $c = $this->source($slug);
        $campaigns = $this->mine($c);
        $parts = array_filter(self::PARTS, fn ($p, $k) => match (true) {
            $p[4] => !$c['is_world'],
            in_array($k, ['reveals', 'journal', 'comments', 'todo'], true) => !$c['is_world'] || $campaigns || ($k === 'reveals' && !$c['is_library']),
            default => true,
        }, ARRAY_FILTER_USE_BOTH);
        $this->app->render('export', ['title' => 'Export', 'ctx' => $c, 'parts' => $parts, 'campaigns' => $campaigns, 'libraries' => $this->ownLibraries($c),
            'others' => array_filter($c['libraries'], fn ($l) => !$l['edits_library']), 'error' => $error]);
    }

    public function make(string $slug): void
    {
        $c = $this->source($slug);
        $parts = array_fill_keys(array_intersect(self::chosen('parts'), array_keys(self::PARTS)), true);
        // Looked up again, so nobody can ask for a campaign or library that is not theirs.
        $campaigns = $c['is_world'] ? array_values(array_filter($this->mine($c), fn ($x) => in_array($x['slug'], self::chosen('campaigns'), true))) : [$c];
        $libraries = array_values(array_filter($this->ownLibraries($c), fn ($l) => in_array($l['world_slug'], self::chosen('libraries'), true)));
        $plain = App::post('kind') === 'markdown';
        $see = App::post('see');
        if (!$plain && App::post('kind') !== 'site' || ($plain && !in_array($see, $c['is_library'] ? ['all'] : ['all', $c['is_world'] ? 'public' : 'party'], true))) {
            throw new HttpError(422, 'Choose what kind of file you want.');
        }
        set_time_limit(0);
        session_write_close(); // other pages can be opened meanwhile
        try {
            $zip = $plain ? new PlainExport($this->app)->make($c, $campaigns, $libraries, $parts, $see) : $this->site($c, $campaigns, $libraries, $parts);
        } catch (NoteException $e) {
            http_response_code(422);
            $this->form($slug, $e->getMessage());
            return;
        }
        $zip->send(($c['is_world'] ? $c['world_slug'] : $c['slug']) . gmdate('-Y-m-d') . ($plain ? '-markdown' : '') . '.zip');
    }

    /** What a person wrote themselves, and for players what is revealed to them: [label, explanation, chosen from the start]. */
    public const OWN = [
        'mine' => ['Your journal entries', 'Also those for “Only me”.', true],
        'said' => ['Your comments', 'Those under notes you can open.', true],
        'messages' => ['Your messages with the game masters', 'Both what you wrote and what they answered.', true],
        'notes' => ['Notes', 'With the parts that you can see, also those revealed to you alone.', false],
        'sessions' => ['Sessions', '', false],
        'pictures' => ['Pictures in them', 'They get new names.', false],
        'comments' => ['Comments under them', 'Also what others wrote.', false],
        'journal' => ['Journal entries that others have shared', '', false],
    ];
    private const WRITTEN = ['mine', 'said', 'messages'];

    public function ownForm(string $slug, string $error = ''): void
    {
        $c = $this->self($slug);
        $this->app->render('export_own', ['title' => 'Export what is yours', 'ctx' => $c, 'onJournal' => true, 'parts' => $parts = $this->ownParts($c), 'written' => array_intersect_key($parts, array_flip(self::WRITTEN)),
            'libraries' => $this->openLibraries($c), 'error' => $error, 'chosen' => $error === '' ? null : self::chosen('parts')]);
    }

    public function makeOwn(string $slug): void
    {
        $c = $this->self($slug);
        $parts = array_fill_keys(array_intersect(self::chosen('parts'), array_keys($this->ownParts($c))), true);
        $libraries = array_values(array_filter($this->openLibraries($c), fn ($l) => in_array($l['world_slug'], self::chosen('libraries'), true)));
        set_time_limit(0);
        session_write_close();
        try {
            $zip = new PlainExport($this->app)->own($c, $libraries, $parts);
        } catch (NoteException $e) {
            http_response_code(422);
            $this->ownForm($slug, $e->getMessage());
            return;
        }
        $zip->send($c['slug'] . '-mine' . gmdate('-Y-m-d') . '.zip');
    }

    /** The campaign as the person sees it. A game master cannot get what belongs to the player they look as. */
    private function self(string $slug): array
    {
        $c = $this->campaign($slug);
        return $c['view_as'] === null ? $c : throw new HttpError(403, 'Go back to your own view to export.');
    }

    private function ownParts(array $c): array
    {
        return array_filter(self::OWN, fn ($k) => match (true) {
            $k === 'messages' => $c['role'] === 'player',
            in_array($k, self::WRITTEN, true) => true,
            default => !$c['is_gm'], // they have the export of the campaign
        }, ARRAY_FILTER_USE_KEY);
    }

    /** @return list<array> the libraries a player can read something in */
    private function openLibraries(array $c): array
    {
        return $c['is_gm'] ? [] : array_values(array_filter($c['libraries'], fn ($l) => $l['viewer']->seesAny()));
    }

    /** @return list<string> */
    private static function chosen(string $name): array
    {
        return array_values(array_filter(is_array($_POST[$name] ?? null) ? $_POST[$name] : [], 'is_string'));
    }

    private function source(string $slug): array
    {
        $c = $this->campaignAsGm($slug);
        return $c['can_edit'] ? $c : throw new HttpError(403, 'Go back to your own view to export.');
    }

    /** @return list<array> the campaigns in a world that the person runs, as they see them themselves */
    private function mine(array $c): array
    {
        return !$c['is_world'] || $c['is_library'] ? [] : array_map(fn ($x) => $this->campaign("c/{$x['slug']}", false),
            array_values(array_filter($this->campaignsIn($c), fn ($x) => in_array($x['role'], ['gm', 'cogm'], true))));
    }

    /** @return list<array> the libraries a campaign uses that the person can edit */
    private function ownLibraries(array $c): array
    {
        return array_values(array_filter($c['libraries'], fn ($l) => $l['edits_library']));
    }

    /**
     * The notes to export that belong to the world, a library, or to one campaign.
     *
     * @return list<array>
     */
    public static function notes(App $app, int $worldId, ?int $campaignId, bool $sessions): array
    {
        return $app->db->all('SELECT * FROM {notes} WHERE world_id = ? AND campaign_id <=> ?' . ($sessions ? '' : " AND type <> 'session'") . ' ORDER BY path', [$worldId, $campaignId]);
    }

    /** A file that another DjevelLama can import. */
    private function site(array $c, array $campaigns, array $libraries, array $parts): Zip
    {
        $zip = new Zip();
        $missing = [];
        $people = [];
        $person = function (int|string $id) use (&$people): ?string {
            $people[$id] ??= $this->app->db->value('SELECT username FROM {users} WHERE id = ?', [$id]);
            return $people[$id];
        };
        $withWorld = $c['is_world'] || isset($parts['world']);
        $about = ['format' => self::FORMAT, 'kind' => $c['is_library'] ? 'library' : ($c['is_world'] ? 'world' : 'campaign'), 'made' => gmdate('Y-m-d\TH:i:s\Z'), 'parts' => array_keys($parts)];
        $w = $this->app->db->one('SELECT name, game_system, theme, picture FROM {worlds} WHERE id = ?', [$c['world_id']]);
        $about['world'] = ['name' => $w['name'], 'game_system' => $w['game_system'], 'theme' => $w['theme'], 'picture' => isset($parts['pictures']) ? $this->picture($zip, $w['picture']) : null];

        $known = [];
        $this->files($zip, 'world', $c, $withWorld ? [null, ...array_column($campaigns, 'id')] : array_column($campaigns, 'id'), $parts, $known, $missing);
        $about['campaigns'] = [];
        foreach ($campaigns as $x) {
            $row = $this->app->db->one('SELECT calendar_uid, today_year, today_month, today_day, created_at FROM {campaigns} WHERE id = ?', [$x['id']]);
            $about['campaigns'][] = ['folder' => $x['slug'], 'name' => $x['name'], 'summary' => $x['summary'], 'game_system' => $x['game_system'], 'theme' => $x['theme'], 'created' => $row['created_at'],
                'picture' => isset($parts['pictures']) ? $this->picture($zip, $x['picture']) : null,
                'today' => isset($known[(string) $row['calendar_uid']]) ? ['calendar' => $row['calendar_uid'], 'date' => [(int) $row['today_year'], (int) $row['today_month'], (int) $row['today_day']]] : null,
                'libraries' => array_map(fn ($l) => ['folder' => $l['world_slug'], 'name' => $l['name'], 'open_types' => $l['open_types']], $x['libraries'])];
            if (isset($parts['journal'])) {
                $this->journal($zip, $x, $missing);
            }
        }
        $about['libraries'] = [];
        foreach ($libraries as $l) {
            $about['libraries'][] = ['folder' => $l['world_slug'], 'name' => $l['name'], 'game_system' => $l['game_system'], 'picture' => isset($parts['pictures']) ? $this->picture($zip, $l['picture']) : null];
            $this->files($zip, "libraries/{$l['world_slug']}", $l, [null], $parts, $known, $missing);
        }
        foreach ($campaigns as $i => $x) {
            // Reveals of entries in a library that is not in the file are kept, for a site that has the same library.
            $also = array_fill_keys(array_merge(...array_map(fn ($l) => array_column($this->app->notes->visible($l, $l['viewer']), 'uid'), $x['libraries'])), true);
            $has = fn (array $r): bool => isset($known[$r['note_uid']]) || isset($also[$r['note_uid']]);
            if (isset($parts['reveals'])) {
                $about['campaigns'][$i]['members'] = array_map(fn ($m) => ['name' => $m['username'], 'role' => $m['role']], $x['members']);
                $about['campaigns'][$i]['reveals'] = array_map(fn ($r) => ['note' => $r['note_uid'], 'part' => $r['secret_key'], 'to' => (int) $r['user_id'] === 0 ? null : $person($r['user_id']), 'at' => $r['created_at']],
                    array_values(array_filter($this->app->db->all('SELECT * FROM {reveals} WHERE campaign_id = ? ORDER BY created_at, note_uid, secret_key, user_id', [$x['id']]),
                        fn ($r) => $has($r) && ((int) $r['user_id'] === 0 || $person($r['user_id']) !== null))));
            }
            if (isset($parts['todo'])) {
                $about['campaigns'][$i]['todo'] = array_map(fn ($r) => ['text' => $r['body'], 'at' => $r['created_at'], 'done' => $r['done_at']], $this->app->todo->all(['campaign_id' => (int) $x['id']]));
            }
            if (isset($parts['comments'])) {
                $about['campaigns'][$i]['comments'] = array_map(fn ($r) => ['note' => $r['note_uid'], 'by' => $person($r['user_id']), 'text' => $r['body'], 'at' => $r['created_at'], 'edited' => $r['edited_at']],
                    array_values(array_filter($this->app->db->all('SELECT * FROM {comments} WHERE campaign_id = ? ORDER BY id', [$x['id']]), $has)));
            }
        }
        if (isset($parts['reveals']) && !$c['is_library']) {
            $about['public'] = array_map(fn ($r) => ['note' => $r['note_uid'], 'part' => $r['secret_key'], 'at' => $r['created_at']], array_values(array_filter(
                $this->app->db->all('SELECT p.* FROM {public_reveals} p JOIN {notes} n ON n.uid = p.note_uid AND COALESCE(n.campaign_id, 0) = p.campaign_id WHERE n.world_id = ? ORDER BY p.note_uid, p.secret_key', [$c['world_id']]), fn ($r) => isset($known[$r['note_uid']]))));
        }
        if ($missing) {
            $about['missing'] = $missing;
        }
        $zip->add('djevellama.json', json_encode($about, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        return $zip;
    }

    /**
     * Notes, pictures, templates, fields and earlier versions, in the same folders as on the site.
     *
     * @param list<int|string|null> $owners null for what the world shares, and the ids of campaigns
     * @param array<string,bool> $known gets the ids of the notes
     */
    private function files(Zip $zip, string $to, array $c, array $owners, array $parts, array &$known, array &$missing): void
    {
        $this->app->worldFiles->locked($c, function () use ($zip, $to, $c, $owners, $parts, &$known, &$missing): void {
            $dir = $this->app->worldFiles->dir($c);
            $add = function (string $path) use ($zip, $to, $dir, &$missing): void {
                $data = is_link("$dir/$path") ? false : @file_get_contents("$dir/$path");
                $data === false ? $missing[] = "$to/$path" : $zip->add("$to/$path", $data, filemtime("$dir/$path"));
            };
            $here = [];
            foreach ($owners as $id) {
                foreach (self::notes($this->app, (int) $c['world_id'], $id === null ? null : (int) $id, isset($parts['sessions'])) as $n) {
                    $add($n['path']);
                    $known[$n['uid']] = true;
                    $here[] = $n;
                    if (isset($parts['history'])) {
                        foreach ($this->app->notes->revisions($c, $n) as $r) {
                            $add(".history/{$n['uid']}/{$r['id']}.md");
                        }
                    }
                }
            }
            if (isset($parts['pictures'])) {
                // Pictures the whole world shares are also needed without its notes, when the campaign's own notes show them.
                $used = array_fill_keys(array_column($this->app->db->all('SELECT DISTINCT x.name_key FROM {note_images} x JOIN {notes} n ON n.id = x.note_id WHERE n.world_id = ? AND n.campaign_id IN (' . implode(',', [0, ...array_map(intval(...), array_filter($owners))]) . ')', [$c['world_id']]), 'name_key'), true);
                foreach ($this->app->db->all('SELECT * FROM {images} WHERE world_id = ? ORDER BY path', [$c['world_id']]) as $x) {
                    if (($x['campaign_id'] === null ? in_array(null, $owners, true) : in_array((int) $x['campaign_id'], array_map(intval(...), $owners), true)) || ($x['campaign_id'] === null && isset($used[$x['name_key']]))) {
                        $add($x['path']);
                    }
                }
            }
            foreach (['.fields/*.yaml', '.tables/*.yaml', '.templates/*.md', '.themes/*.yaml', ...isset($parts['pictures']) ? ['.themes/*.jpg', '.themes/*.png', '.themes/*.webp'] : []] as $own) {
                foreach (glob(addcslashes($dir, '\\*?[') . "/$own") ?: [] as $file) {
                    $add(substr($file, strlen($dir) + 1));
                }
            }
        });
    }

    private function journal(Zip $zip, array $c, array &$missing): void
    {
        foreach ($this->shared($c) as $j) {
            $path = ".journals/{$c['slug']}/{$j['uid']}.md";
            try {
                $zip->add("world/$path", new Document(['id' => $j['uid'], 'title' => $j['title'], 'author' => $j['username'], 'readers' => $j['readers'], 'written' => $j['created_at']], $this->app->journal->read($c, $j)[0])->toString());
            } catch (NoteException $e) {
                $missing[] = "world/$path";
            }
        }
    }

    /** @return list<array> the journal entries that may be exported */
    private function shared(array $c): array
    {
        return $this->app->journal->readable($c, (int) $this->app->auth->user()['id'], "AND j.readers <> 'me'");
    }

    private function picture(Zip $zip, ?string $id): ?string
    {
        $data = $id === null ? false : @file_get_contents("{$this->app->dataDir}/pictures/$id");
        $type = $data === false ? '' : (string) (@getimagesizefromstring($data)['mime'] ?? '');
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$type] ?? null;
        if ($ext === null) {
            return null;
        }
        $zip->add("covers/$id.$ext", $data);
        return "$id.$ext";
    }
}
