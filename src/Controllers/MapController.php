<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\Redirect;
use DjevelLama\Notes\{NoteException, Pins, Viewer, WikiLinks};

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
        $db = $this->app->db;
        $db->transaction(function () use ($db, $c, $uid, $id, $pin): void {
            if (!$pin['hidden']) {
                // In every campaign, so that hiding it later never brings back an old reveal.
                $db->run('DELETE FROM {reveals} WHERE note_uid = ? AND secret_key = ?', [$uid, $id]);
                return;
            }
            $db->run('DELETE FROM {reveals} WHERE campaign_id = ? AND note_uid = ? AND secret_key = ?', [$c['id'], $uid, $id]);
            foreach ($this->chosen($c) as $userId) {
                $db->run('INSERT INTO {reveals} VALUES (?,?,?,?,UTC_TIMESTAMP())', [$c['id'], $uid, $id, $userId]);
            }
        });
        throw new Redirect("/c/$slug/note/$uid");
    }

    public function delete(string $slug, string $uid, string $id): void
    {
        [$c, $map] = $this->map($slug, $uid);
        $this->app->notes->changePins($c, $map, fn (array $pins): array => array_diff_key($pins, [$id => true]));
        $this->app->db->run('DELETE FROM {reveals} WHERE note_uid = ? AND secret_key = ?', [$uid, $id]);
        throw new Redirect("/c/$slug/note/$uid");
    }

    /** @return list<int> the ticked users, 0 being the whole party */
    private function chosen(array $c): array
    {
        $allowed = [0, ...array_map(fn ($p) => (int) $p['id'], $c['players'])];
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
        return [$c, $map, Pins::read($this->app->notes->read($c, $map)[0]->meta)];
    }

    private function showForm(array $c, array $map, string $id, array $pin, string $error = '', ?string $choice = null, ?array $to = null): void
    {
        $gm = new Viewer($this->app->db, (int) $c['id'], true, 0);
        $hit = $this->app->notes->names($c)[WikiLinks::key($pin['note'])] ?? null;
        $to ??= array_map('intval', array_column($this->app->db->all('SELECT user_id FROM {reveals} WHERE campaign_id = ? AND note_uid = ? AND secret_key = ?', [$c['id'], $map['uid'], $id === '' ? '-' : $id]), 'user_id'));
        $this->app->render('pin', ['title' => $id === '' ? 'New pin' : 'Change pin', 'ctx' => $c, 'note' => $map, 'id' => $id, 'pin' => $pin, 'error' => $error, 'to' => $to,
            'choice' => $choice ?? ($pin['note'] === '' ? '' : ($hit['uid'] ?? 'keep')), 'choices' => $this->app->notes->tree($c, $gm)->flat()]);
    }
}
