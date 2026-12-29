<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\{HttpError, Redirect};
use DjevelLama\Notes\NoteException;

/** Finds places in other notes that could link to a note. */
final class MentionController extends Controller
{
    public function index(string $slug, string $uid): void
    {
        [$c, $note, $names] = $this->target($slug, $uid);
        $from = min(1_000_000, max(0, (int) App::query('from')));
        $this->app->render('mentions', ['title' => 'Missing links to ' . $note['title'], 'ctx' => $c, 'note' => $note, 'names' => $names, 'from' => $from]
            + $this->app->mentions->find($c, $note, $names, $from));
    }

    public function link(string $slug, string $uid): void
    {
        [$c, , $names] = $this->target($slug, $uid);
        $chosen = [];
        foreach (is_array($_POST['link'] ?? null) ? $_POST['link'] : [] as $x) {
            if (is_string($x) && preg_match('/^([a-z0-9]{12}):([0-9a-f]{40}):([bp]\d*-\d+)$/D', $x, $m)) {
                $chosen["$m[1]:$m[2]"][] = $m[3];
            }
        }
        $links = $notes = 0;
        $changed = [];
        foreach ($chosen as $key => $ids) {
            [$other, $hash] = explode(':', $key);
            $other = $this->app->notes->find($c, $other);
            if ($other === null || $other['uid'] === $uid) {
                continue;
            }
            try {
                $made = $this->app->mentions->link($c, $other, $hash, $names, $ids);
                $links += $made;
                $notes += (int) ($made > 0);
            } catch (NoteException) {
                $changed[] = "“{$other['title']}”";
            }
        }
        $said = $links === 0 ? 'No links were made.' : 'Made ' . ($links === 1 ? 'one link' : "$links links") . ' in ' . ($notes === 1 ? 'one note' : "$notes notes") . '.';
        App::flash($chosen === [] ? 'Tick the places that should become links first.' : $said
            . ($changed ? ' Left out ' . implode(', ', $changed) . ', because it was changed after this page was opened. Try again.' : ''));
        $from = (int) App::post('from');
        throw new Redirect("/c/$slug/note/$uid/mentions" . ($from > 0 ? "?from=$from" : ''));
    }

    /** @return array{array,array,list<string>} */
    private function target(string $slug, string $uid): array
    {
        $c = $this->campaignAsGm($slug);
        $note = $this->app->notes->find($c, $uid) ?? throw App::notFound();
        try {
            [$doc] = $this->app->notes->read($c, $note);
        } catch (NoteException $e) {
            throw new HttpError(500, $e->getMessage());
        }
        return [$c, $note, $this->app->mentions->names($c, $note, $doc)];
    }
}
