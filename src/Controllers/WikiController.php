<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\{HttpError, Redirect};
use DjevelLama\Notes\{NoteException, Secrets, Types, Viewer};

/**
 * The public wiki of a world, for reading only and without login. Everyone gets the same pages, whoever they are.
 * Nothing about people belongs here: no usernames, members or real dates.
 */
final class WikiController extends Controller
{
    use ShowsNotes;

    /** The worlds whose wikis are on. */
    public function index(): void
    {
        $this->app->render('wiki_list', ['title' => 'Public worlds', 'wikis' => $this->wikis()]);
    }

    public function home(string $where): void
    {
        $c = $this->wiki($where);
        $byType = array_fill_keys(array_keys(Types::ALL), []);
        foreach ($c['tree']->notes as $n) {
            $byType[$n['type']][] = $n;
        }
        $this->page('wiki_home', ['title' => $c['name'], 'byType' => array_filter($byType)], $c);
    }

    public function show(string $where, string $uid): void
    {
        $c = $this->wiki($where);
        $note = $this->app->notes->find($c, $uid);
        if ($note === null || !$c['viewer']->canSee($uid)) {
            throw App::notFound();
        }
        if ($c['id'] !== 0 && $note['campaign_id'] === null) {
            throw new Redirect("/{$c['main_path']}/note/$uid");
        }
        try {
            [$doc] = $this->app->notes->read($c, $note);
        } catch (NoteException) {
            throw new HttpError(500, 'This page cannot be read right now.');
        }
        $v = $c['viewer'];
        $resolver = $this->resolver($c, $v);
        $pictures = $this->pictures($c, $v);
        $backlinks = $this->app->notes->backlinks($c, $note, $v);
        $onMaps = $this->app->notes->onMaps($c, $note, $v, $backlinks);
        $this->page('wiki_note', ['when' => $this->when($c, $doc), 'played' => null, 'onMaps' => $onMaps,
            'map' => $note['type'] === 'map' ? $this->map($c, $v, $uid, $doc, []) : null,
            'cal' => $note['type'] === 'calendar' ? CalendarController::view($this->app, $c, $note, $doc, $v) : null,
            'title' => $note['title'], 'note' => $note, 'doc' => $doc, 'props' => $this->properties($doc, $resolver, $pictures), 'stats' => $this->stats($c, $v, $note, $doc, $resolver, []),
            'body' => $this->renderNodes(Secrets::parse($doc->body), $c, $v, $uid, $resolver, $pictures, null),
            'backlinks' => array_filter($backlinks, fn ($b) => !in_array($b['uid'], array_column($onMaps, 'uid'), true))], $c);
    }

    /** A campaign's section shows the world's events too, so its own have a place among them. */
    public function timeline(string $where): void
    {
        $c = $this->wiki($where);
        $data = CalendarController::timelineData($this->app, $c, $c['viewer']);
        if ($data['uid'] === null) {
            throw App::notFound();
        }
        foreach ($data['years'] as &$entries) {
            $entries = array_map(fn ($x) => ['played' => null] + $x, $entries);
        }
        unset($entries, $data['ctx']);
        $this->page('timeline', $data, $c);
    }

    public function image(string $where, string $uid): void
    {
        $c = $this->wiki($where);
        $image = $this->app->images->findVisible($c, $c['viewer'], $uid) ?? throw App::notFound();
        $file = $this->app->images->file($c, $image);
        if (!is_file($file)) {
            throw App::notFound();
        }
        $this->sendImage($file, $image['mime'], $uid);
    }

    /** Looks in the main part and every campaign's section. */
    public function search(string $slug): void
    {
        $c = $this->wiki($slug);
        $q = mb_substr(App::query('q'), 0, 200);
        $results = $this->app->notes->search($c, $c['viewer'], $q);
        foreach ($c['sections'] as $s) {
            $in = ['id' => (int) $s['id']] + $c;
            foreach ($this->app->notes->search($in, Viewer::forPublic($this->app->db, $in['id'], $this->app->fields->ruler($in)), $q) as $n) {
                if ($n['campaign_id'] !== null) {
                    $results[] = $n + ['section' => $s];
                }
            }
        }
        usort($results, fn ($a, $b) => $b['in_title'] <=> $a['in_title']);
        $this->page('wiki_search', ['title' => 'Search', 'q' => $q, 'results' => array_slice($results, 0, 100)], $c);
    }

    private function page(string $template, array $vars, array $c): void
    {
        $href = fn (array $n): string => url(note_path(isset($n['section']) ? ['path' => "{$c['main_path']}/c/{$n['section']['slug']}"] + $c : $c, $n));
        $this->app->render($template, $vars + ['wiki' => $c, 'ctx' => $c, 'href' => $href], 'wiki_layout');
    }

    /**
     * The main part of a wiki, or a campaign's section of it. While the wiki is off, only those who edit the world or run a
     * campaign in it can open it, and then only with the campaigns they run. For others it does not exist.
     *
     * @param string $where the world's address name, and '/c/' and the campaign's for a section
     */
    private function wiki(string $where): array
    {
        [$slug, $campaign] = explode('/c/', $where) + [1 => ''];
        $db = $this->app->db;
        $w = $db->one('SELECT id, slug, name, picture, wiki_on, theme FROM {worlds} WHERE slug = ? AND is_library = 0 AND deleted_at IS NULL', [$slug]) ?? throw App::notFound();
        // A section exists only once something in it is public.
        $sections = $db->all("SELECT c.id, c.slug, c.name, c.picture FROM {campaigns} c WHERE c.world_id = ? AND EXISTS (SELECT 1 FROM {notes} n
            JOIN {public_reveals} p ON p.note_uid = n.uid AND p.campaign_id = n.campaign_id AND p.secret_key = '' WHERE n.campaign_id = c.id) ORDER BY c.name", [$w['id']]);
        if (!$w['wiki_on']) {
            $me = (int) ($this->app->auth->user()['id'] ?? 0);
            $runs = array_column($db->all("SELECT c.id FROM {campaigns} c JOIN {members} m ON m.campaign_id = c.id WHERE c.world_id = ? AND m.user_id = ? AND m.role IN ('gm','cogm')", [$w['id'], $me]), 'id');
            if (!$runs && !$this->editsWorld((int) $w['id'], $me)) {
                throw App::notFound();
            }
            $sections = array_values(array_filter($sections, fn ($s) => in_array($s['id'], $runs, true)));
        }
        $section = $campaign === '' ? null : array_find($sections, fn ($s) => $s['slug'] === $campaign) ?? throw App::notFound();
        $id = (int) ($section['id'] ?? 0);
        $c = ['id' => $id, 'world_id' => $w['id'], 'world_slug' => $w['slug'], 'slug' => $campaign, 'path' => "wiki/$where", 'theme' => $w['theme'], 'main_path' => "wiki/$slug", 'name' => $section['name'] ?? $w['name'], 'world_name' => $w['name'], 'picture' => $section === null ? $w['picture'] : $section['picture'],
            'sections' => $sections, 'is_preview' => !$w['wiki_on'], 'viewer' => Viewer::forPublic($db, $id, $this->app->fields->ruler(['id' => $id, 'world_id' => $w['id'], 'world_slug' => $w['slug']])),
            // No current date, since nobody has made that public.
            'calendar_uid' => null, 'can_edit' => false, 'can_reveal' => false, 'is_gm' => false, 'is_world' => false, 'is_library' => false, 'players' => []];
        $visible = $this->app->notes->visible($c, $c['viewer']);
        return $c + ['has_calendar' => array_any($visible, fn ($n) => $n['type'] === 'calendar'), 'tree' => new \DjevelLama\Notes\Tree(array_values(array_filter($visible, fn ($n) => $section === null || $n['campaign_id'] !== null)))];
    }
}
