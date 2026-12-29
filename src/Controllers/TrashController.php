<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\Redirect;
use DjevelLama\Notes\NoteException;

/** What game masters have deleted, until they restore it or remove it for good. */
final class TrashController extends Controller
{
    public function index(string $slug): void
    {
        $c = $this->campaignAsGm($slug);
        $this->app->render('trash', ['title' => 'Trash', 'ctx' => $c, 'items' => $this->items($c)]);
    }

    public function picture(string $slug, string $id): void
    {
        $item = $this->item($this->campaignAsGm($slug), $id);
        $info = $item['type'] === null ? @getimagesize($item['file']) : false;
        if (!$info) {
            throw App::notFound();
        }
        $this->sendImage($item['file'], $info['mime'], $id);
    }

    public function restore(string $slug, string $id): void
    {
        $c = $this->campaignAsGm($slug);
        $item = $this->item($c, $id);
        try {
            if ($item['type'] === null) {
                $name = $this->app->images->restore($c, $item);
                App::flash($name === $item['title'] ? "Restored {$name}." : "Restored {$item['title']} as {$name}, because another picture has its old name. Notes that show the old name show the other picture.");
                throw new Redirect("/c/$slug/trash");
            }
            $note = $this->app->notes->restore($c, $item);
        } catch (NoteException $e) {
            App::flash($e->getMessage());
            throw new Redirect("/c/$slug/trash");
        }
        App::flash($note['title'] === $item['title'] ? "Restored “{$note['title']}”." : "Restored as “{$note['title']}”, because another note is now called “{$item['title']}”. Links with the old title lead to the other note.");
        throw new Redirect("/c/$slug/note/{$note['uid']}");
    }

    public function remove(string $slug, string $id): void
    {
        $c = $this->campaignAsGm($slug);
        $item = $this->item($c, $id);
        $this->app->trash->remove($c, $item);
        App::flash("Removed “{$item['title']}” for good.");
        throw new Redirect("/c/$slug/trash");
    }

    public function empty(string $slug): void
    {
        $c = $this->campaignAsGm($slug);
        // Only what was on the page, not what someone else has deleted since.
        $items = array_intersect_key($this->items($c), array_flip(explode(' ', App::post('ids'))));
        foreach ($items as $item) {
            $this->app->trash->remove($c, $item);
        }
        App::flash($items ? 'The trash has been emptied.' : 'Nothing was removed.');
        throw new Redirect("/c/$slug/trash");
    }

    private function items(array $c): array
    {
        return $this->app->trash->all($c, (int) $this->app->auth->user()['id']);
    }

    private function item(array $c, string $id): array
    {
        return $this->items($c)[$id] ?? throw App::notFound();
    }
}
