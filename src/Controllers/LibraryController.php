<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\{HttpError, Redirect};
use DjevelLama\Notes\{NoteException, Types};

/** Rules libraries as a campaign uses them. Writing in one is done in the library itself, with the same pages as a world. */
final class LibraryController extends Controller
{
    /** Which libraries the campaign uses, and what players can read in them. */
    public function index(string $slug): void
    {
        $c = $this->campaignAsOwner($slug);
        $counts = [];
        foreach ([...$c['libraries'], ...$more = $this->available($c)] as $l) {
            $counts[$l['world_id']] = $this->app->notes->counts((int) $l['world_id']);
        }
        $this->app->render('libraries', ['title' => 'Rules libraries', 'ctx' => $c, 'more' => $more, 'counts' => $counts, 'systems' => \DjevelLama\Notes\Systems::all()]);
    }

    public function change(string $slug): void
    {
        $c = $this->campaignAsOwner($slug);
        $db = $this->app->db;
        $id = (int) App::post('library');
        $mine = array_find($c['libraries'], fn ($l) => (int) $l['world_id'] === $id);
        switch (App::post('action')) {
            case 'add':
                $new = array_find($this->available($c), fn ($l) => (int) $l['world_id'] === $id) ?? throw App::notFound();
                $db->run('INSERT IGNORE INTO {campaign_libraries} (campaign_id, library_id) VALUES (?,?)', [$c['id'], $id]);
                App::flash("The campaign now uses {$new['name']}. Players see nothing in it until you choose what they can read.");
                break;
            case 'remove':
                $mine ?? throw App::notFound();
                $db->run('DELETE FROM {campaign_libraries} WHERE campaign_id = ? AND library_id = ?', [$c['id'], $id]);
                App::flash("The campaign no longer uses {$mine['name']}.");
                break;
            case 'save':
                $mine ?? throw App::notFound();
                $open = array_intersect(array_keys(Types::ALL), array_filter((array) ($_POST['open'] ?? []), 'is_string'));
                $db->run('UPDATE {campaign_libraries} SET open_types = ? WHERE campaign_id = ? AND library_id = ?', [implode(',', $open), $c['id'], $id]);
                App::flash('Saved.');
                break;
            default:
                throw new HttpError(422, 'Choose what to do.');
        }
        throw new Redirect("/$slug/rules");
    }

    public function home(string $where): void
    {
        $l = $this->campaign($where);
        $counts = array_count_values(array_column($this->app->notes->visible($l, $l['viewer']), 'type'));
        $this->app->render('library', ['title' => $l['name'], 'ctx' => $l, 'counts' => array_replace(array_intersect_key(Types::ALL, $counts), $counts)]);
    }

    public function copy(string $where, string $uid): void
    {
        $l = $this->campaignAsGm($where);
        $c = $l['campaign'];
        $note = $this->app->notes->find($l, $uid) ?? throw App::notFound();
        try {
            $new = $this->app->notes->copy($l, $note, $c, App::post('scope') === 'campaign');
        } catch (NoteException $e) {
            App::flash($e->getMessage());
            throw new Redirect("/$where/note/$uid");
        }
        App::flash('Copied. Links now lead to your copy, which players cannot see until you reveal it.');
        throw new Redirect("/{$c['path']}/note/$new");
    }

    /** A note from a campaign or a world, for everyone who uses the library. The original stays as it is. */
    public function give(string $where, string $uid): void
    {
        $c = $this->campaign($where);
        if (!$c['can_edit'] || $c['is_library']) {
            throw App::notFound();
        }
        $note = $this->app->notes->find($c, $uid) ?? throw App::notFound();
        $l = array_find($this->librariesFor($note), fn ($l) => $l['id'] == App::post('library')) ?? throw App::notFound();
        try {
            $new = $this->app->notes->copy($c, $note, $this->campaign("w/{$l['slug']}"), false);
        } catch (NoteException $e) {
            App::flash($e->getMessage());
            throw new Redirect("/$where/note/$uid");
        }
        App::flash("Copied to {$l['name']}. Links in it only work if the library has a note with that name.");
        throw new Redirect("/w/{$l['slug']}/note/$new");
    }

    /** @return list<array> the libraries this user may add to the campaign */
    private function available(array $c): array
    {
        $me = $this->app->auth->user()['id'];
        return $this->app->db->all('SELECT w.id AS world_id, w.slug, w.name, w.game_system, w.is_shared, o.username AS owner, (w.owner_id = ? OR EXISTS (SELECT 1 FROM {world_editors} e WHERE e.world_id = w.id AND e.user_id = ?)) AS edits
            FROM {worlds} w JOIN {users} o ON o.id = w.owner_id WHERE w.is_library = 1 AND w.deleted_at IS NULL AND NOT EXISTS (SELECT 1 FROM {campaign_libraries} x WHERE x.library_id = w.id AND x.campaign_id = ?)
            HAVING edits OR is_shared ORDER BY w.name, w.id', [$me, $me, $c['id']]);
    }
}
