<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\{HttpError, Redirect};
use DjevelLama\Notes\NoteException;

/** Comments under notes, and the private conversations between players and game masters. */
final class TalkController extends Controller
{
    use ShowsNotes;

    /** @return list<array> with the text as HTML, as the viewer sees it */
    public static function read(App $app, array $c, array $items): array
    {
        $self = new self($app);
        $resolver = $self->resolver($c, $c['viewer']);
        return array_map(fn ($x) => ['html' => $app->markdown->html($x['body'], $resolver)] + $x, $items);
    }

    public function comment(string $slug, string $uid, string $id = ''): void
    {
        $c = $this->campaign($slug);
        $user = $this->app->auth->user();
        if (!$c['viewer']->canSee($uid) || !$this->app->notes->find($c, $uid)) {
            throw App::notFound();
        }
        if ($c['view_as'] !== null) {
            throw new HttpError(403, 'Go back to your own view to write comments.');
        }
        try {
            if ($id === '') {
                $this->app->talk->comment($c, $uid, (int) $user['id'], App::post('body'));
            } else {
                $x = array_find($this->app->talk->comments($c, $uid), fn ($x) => (string) $x['id'] === $id) ?? throw App::notFound();
                $mine = (int) $x['user_id'] === (int) $user['id'];
                if (App::post('action') === 'delete' && ($mine || $c['is_gm'])) {
                    $this->app->talk->deleteComment($x);
                } elseif ($mine) {
                    $this->app->talk->editComment($x, App::post('body'));
                } else {
                    throw App::notFound();
                }
            }
        } catch (NoteException $e) {
            throw new HttpError(422, $e->getMessage() . ' Go back to change it.');
        }
        throw new Redirect("/$slug/note/$uid#comments");
    }

    public function messages(string $slug, ?string $player = null, string $error = '', string $text = ''): void
    {
        $c = $this->mayTalk($slug);
        $me = (int) $this->app->auth->user()['id'];
        $people = $c['is_gm'] ? $this->app->talk->conversations($c, $me) : [];
        $with = $c['is_gm'] ? ($player === null ? null : array_find($people, fn ($p) => (string) $p['id'] === $player) ?? throw App::notFound()) : null;
        if ($c['is_gm'] && $with === null) {
            $this->app->render('messages', ['title' => 'Messages', 'ctx' => $c, 'onMessages' => true, 'people' => $people]);
            return;
        }
        if (!$c['is_gm'] && $player !== null) {
            throw App::notFound();
        }
        $id = (int) ($with['id'] ?? $me);
        $items = $this->app->talk->messages($c, $id);
        if ($items) {
            $this->app->talk->hasRead($c, $id, $me, (int) end($items)['id']);
            $c['unread'] = $this->app->talk->unread($c, $me);
        }
        $this->app->render('conversation', ['title' => $with ? "Messages with {$with['username']}" : 'Messages', 'ctx' => $c, 'onMessages' => true, 'with' => $with, 'items' => self::read($this->app, $c, $items), 'me' => $me, 'error' => $error, 'text' => $text]);
    }

    public function send(string $slug, ?string $player = null): void
    {
        $c = $this->mayTalk($slug);
        $me = (int) $this->app->auth->user()['id'];
        if ($c['is_gm'] ? $player === null || !in_array($player, array_map(strval(...), array_column($this->app->talk->conversations($c, $me), 'id')), true) : $player !== null) {
            throw App::notFound();
        }
        try {
            $this->app->talk->write($c, (int) ($player ?? $me), $me, App::post('body'));
        } catch (NoteException $e) {
            http_response_code(422);
            $this->messages($slug, $player, $e->getMessage(), App::post('body'));
            return;
        }
        throw new Redirect("/$slug/messages" . ($player === null ? '' : "/$player") . '#latest');
    }

    private function mayTalk(string $slug): array
    {
        $c = $this->campaign($slug);
        if ($c['view_as'] !== null) {
            throw new HttpError(403, 'Go back to your own view to read messages.');
        }
        return $c['is_gm'] || $c['role'] === 'player' ? $c : throw App::notFound();
    }
}
