<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\Redirect;
use DjevelLama\Notes\{NoteException, Pins, Reveals, Viewer, WikiLinks};

/** Adds, moves and removes pins on a map. NoteController shows the map itself. */
final class MapController extends Controller
{
    public function form(string $slug, string $uid, string $id = ''): void
    {
        [$c, $map, $pins] = $this->map($slug, $uid);
        if ($id !== '' && !isset($pins[$id])) {
            throw App::notFound();
        }
        $this->showForm($c, $map, $id, $pins[$id] ?? Pins::clean(50, 50, '', ''));
    }

    public function save(string $slug, string $uid, string $id = ''): void
    {
        [$c, $map] = $this->map($slug, $uid);
        $moveOnly = $id !== '' && !isset($_POST['note']);
        $label = App::post('label');
        $choice = App::post('note');
        $pin = Pins::clean(str_replace(',', '.', App::post('x')), str_replace(',', '.', App::post('y')), '', $label, App::post('who') === 'chosen');
        try {
            if (!$moveOnly) {
                if ($choice === 'new' || $choice === '') {
                    if ($pin['label'] === '') {
                        throw new NoteException('Choose a note or write a label.');
                    }
                    if ($choice === 'new') {
                        $pin = Pins::clean($pin['x'], $pin['y'], $pin['label'], '', $pin['hidden']);
                    }
                } elseif ($choice !== 'keep') {
                    $note = $this->app->notes->find($c, $choice) ?? throw new NoteException('That note no longer exists. Choose another.');
                    $pin['note'] = $note['title'];
                }
            }
            $this->app->notes->changePins($c, $map, function (array $pins) use (&$id, $pin, $moveOnly, $choice): array {
                if ($id !== '' && !isset($pins[$id])) {
                    throw new NoteException('That pin has been removed since you opened the map.');
                }
                if ($moveOnly) {
                    $pin = ['x' => $pin['x'], 'y' => $pin['y']] + $pins[$id];
                } elseif ($choice === 'keep') {
                    $pin['note'] = $pins[$id]['note'] ?? '';
                }
                if ($id === '') {
                    do {
                        $id = Pins::newId();
                    } while (isset($pins[$id]));
                }
                $pins[$id] = $pin;
                return $pins;
            });
        } catch (NoteException $e) {
            http_response_code(422);
            if ($moveOnly) {
                header('Content-Type: text/plain; charset=utf-8');
                echo $e->getMessage();
                return;
            }
            $this->showForm($c, $map, $id, $pin, $e->getMessage(), $choice, $this->chosen($c));
            return;
        }
        if ($moveOnly) {
            http_response_code(204);
            return;
        }
        if ($pin['hidden']) {
            $to = $this->chosen($c);
            if (!$c['is_world']) {
                $this->app->reveals->set($c, $uid, $id, array_values(array_diff($to, [Reveals::EVERYONE])));
            }
            if ($c['may_publish']) {
                $this->app->reveals->setPublic($map, $id, in_array(Reveals::EVERYONE, $to, true));
            }
        } else {
            $this->app->reveals->forget($uid, $id);
        }
        throw new Redirect("/$slug/note/$uid");
    }

    public function delete(string $slug, string $uid, string $id): void
    {
        [$c, $map] = $this->map($slug, $uid);
        $this->app->notes->changePins($c, $map, fn (array $pins): array => array_diff_key($pins, [$id => true]));
        $this->app->reveals->forget($uid, $id);
        throw new Redirect("/$slug/note/$uid");
    }

    /** @return list<int> the ticked users, 0 being the whole party and -1 everyone */
    private function chosen(array $c): array
    {
        $allowed = [Reveals::EVERYONE, 0, ...array_map(fn ($p) => (int) $p['id'], $c['players'])];
        return array_values(array_intersect($allowed, array_map('intval', array_filter((array) ($_POST['to'] ?? []), 'is_string'))));
    }

    /** @return array{array,array,array} the campaign, the map's note and its pins */
    private function map(string $slug, string $uid): array
    {
        $c = $this->campaignAsGm($slug);
        $map = $this->app->notes->find($c, $uid);
        if ($map === null || $map['type'] !== 'map') {
            throw App::notFound();
        }
        $c['may_publish'] = Reveals::mayPublish($c, $map);
        return [$c, $map, Pins::read($this->app->notes->read($c, $map)[0]->meta)];
    }

    private function showForm(array $c, array $map, string $id, array $pin, string $error = '', ?string $choice = null, ?array $to = null): void
    {
        $gm = new Viewer($this->app->db, (int) $c['id'], true, 0);
        $hit = $this->app->notes->names($c)[WikiLinks::key($pin['note'])] ?? null;
        $to ??= $this->app->reveals->of($c, $map)[$id === '' ? '-' : $id] ?? [];
        $this->app->render('pin', ['title' => $id === '' ? 'New pin' : 'Change pin', 'ctx' => $c, 'note' => $map, 'id' => $id, 'pin' => $pin, 'error' => $error, 'to' => $to,
            'choice' => $choice ?? ($pin['note'] === '' ? '' : ($hit['uid'] ?? 'keep')), 'choices' => $this->app->notes->tree($c, $gm)->flat()]);
    }
}
