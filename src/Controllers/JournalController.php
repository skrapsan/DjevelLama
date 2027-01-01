<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\{HttpError, Redirect};
use DjevelLama\Notes\NoteException;

final class JournalController extends Controller
{
    use ShowsNotes;

    public function index(string $slug): void
    {
        $c = $this->campaign($slug);
        $entries = $this->app->journal->readable($c, $this->me());
        $writers = array_column($entries, 'username', 'user_id');
        $by = App::query('by');
        $this->app->render('journal', ['title' => 'Journal', 'ctx' => $c, 'onJournal' => true, 'writers' => $writers, 'by' => isset($writers[$by]) ? $by : '', 'me' => $this->me(),
            'entries' => isset($writers[$by]) ? array_filter($entries, fn ($e) => (string) $e['user_id'] === $by) : $entries]);
    }

    public function show(string $slug, string $uid): void
    {
        $c = $this->campaign($slug);
        $entry = $this->entry($c, $uid);
        try {
            [$body] = $this->app->journal->read($c, $entry);
        } catch (NoteException $e) {
            throw new HttpError(500, $e->getMessage());
        }
        $this->app->render('journal_entry', ['title' => $entry['title'], 'ctx' => $c, 'onJournal' => true, 'entry' => $entry, 'body' => $this->app->markdown->html($body, $this->resolver($c, $c['viewer'])), 'mine' => $this->isMine($c, $entry)]);
    }

    public function form(string $slug, ?string $uid = null, ?array $in = null, string $error = ''): void
    {
        $c = $this->writer($slug);
        $entry = $uid === null ? null : $this->mine($c, $uid);
        if ($in === null) {
            try {
                [$body, $hash] = $entry ? $this->app->journal->read($c, $entry) : ['', ''];
            } catch (NoteException $e) {
                throw new HttpError(500, $e->getMessage());
            }
            $in = ['title' => $entry['title'] ?? '', 'body' => $body, 'readers' => $entry['readers'] ?? '', 'hash' => $hash];
        }
        $this->app->render('journal_form', ['title' => $entry ? "Edit {$entry['title']}" : 'New journal entry', 'ctx' => $c, 'onJournal' => true, 'entry' => $entry, 'in' => $in, 'error' => $error]);
    }

    public function save(string $slug, ?string $uid = null): void
    {
        $c = $this->writer($slug);
        $entry = $uid === null ? null : $this->mine($c, $uid);
        $in = ['title' => App::post('title'), 'body' => App::post('body'), 'readers' => App::post('readers'), 'hash' => App::post('hash')];
        try {
            $uid = $this->app->journal->save($c, $this->me(), $this->app->auth->user()['username'], $entry, $in['title'], $in['body'], $in['readers'], $in['hash']);
        } catch (NoteException $e) {
            http_response_code(422);
            $this->form($slug, $entry['uid'] ?? null, $in, $e->getMessage());
            return;
        }
        App::flash('Saved.');
        throw new Redirect("/$slug/journal/$uid");
    }

    public function delete(string $slug, string $uid): void
    {
        $c = $this->writer($slug);
        $this->app->journal->delete($c, $this->mine($c, $uid));
        App::flash('The entry is deleted.');
        throw new Redirect("/$slug/journal");
    }

    /** Titles to suggest for links: only those the writer knows of. */
    public function names(string $slug): void
    {
        $c = $this->campaign($slug);
        $titles = array_merge(...array_map(fn ($x) => array_column($this->app->notes->visible($x, $x['viewer']), 'title'), [$c, ...$c['libraries']]));
        header('Content-Type: application/json');
        echo json_encode(['notes' => array_values(array_unique($titles)), 'images' => [], 'pictures' => (object) []], JSON_THROW_ON_ERROR);
    }

    private function me(): int
    {
        return (int) $this->app->auth->user()['id'];
    }

    private function entry(array $c, string $uid): array
    {
        return $this->app->journal->find($c, $this->me(), $uid) ?? throw App::notFound();
    }

    private function isMine(array $c, array $entry): bool
    {
        return $c['view_as'] === null && (int) $entry['user_id'] === $this->me();
    }

    private function mine(array $c, string $uid): array
    {
        $entry = $this->entry($c, $uid);
        return $this->isMine($c, $entry) ? $entry : throw App::notFound();
    }

    private function writer(string $slug): array
    {
        $c = $this->campaign($slug);
        return $c['view_as'] === null ? $c : throw new HttpError(403, 'Go back to your own view to write in your journal.');
    }
}
