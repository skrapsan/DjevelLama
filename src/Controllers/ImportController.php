<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\{HttpError, Redirect};
use DjevelLama\Notes\{ImageStore, NoteException, WorldFiles};

/** Import of a file from ExportController: upload it, see what is in it, and then confirm. Until then nothing but the file is kept. */
final class ImportController extends Controller
{
    private const KEEP = 86400;

    public function form(string $error = ''): void
    {
        $this->app->auth->requireUser();
        $this->app->render('import', ['title' => 'Import', 'error' => $error, 'most' => intdiv(ImageStore::uploadLimit(), 1 << 20)]);
    }

    public function upload(): void
    {
        $user = $this->app->auth->requireUser();
        $this->tidy();
        $file = $_FILES['file'] ?? null;
        $error = is_array($file) && is_int($file['error']) ? $file['error'] : UPLOAD_ERR_INI_SIZE;
        try {
            if ($error !== UPLOAD_ERR_OK) {
                throw new NoteException(match ($error) {
                    UPLOAD_ERR_NO_FILE => 'Choose a file first.',
                    UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The file is too large for this server. Export it again without pictures or earlier versions.',
                    default => 'The file did not arrive in one piece. Try again.',
                });
            }
            $id = bin2hex(random_bytes(12));
            new SiteImport($this->app, $file['tmp_name'])->plan();
            WorldFiles::ensureDir(dirname($this->file($id, (int) $user['id'])));
            if (!move_uploaded_file($file['tmp_name'], $this->file($id, (int) $user['id']))) {
                throw new NoteException('The server could not keep the file. Check free space and write permissions for data/.');
            }
        } catch (NoteException $e) {
            http_response_code(422);
            $this->form($e->getMessage());
            return;
        }
        throw new Redirect("/import/$id");
    }

    public function preview(string $id, string $error = ''): void
    {
        [$user, $file] = $this->mine($id);
        try {
            $plan = new SiteImport($this->app, $file)->plan();
        } catch (NoteException $e) {
            throw new HttpError(422, $e->getMessage());
        }
        $this->app->render('import_plan', ['title' => 'Import ' . $plan['name'], 'id' => $id, 'plan' => $plan, 'usable' => $this->libraries((int) $user['id']), 'error' => $error,
            'known' => $this->knownPeople((int) $user['id'])]);
    }

    public function import(string $id): void
    {
        [$user, $file] = $this->mine($id);
        if (App::post('action') === 'cancel') {
            @unlink($file);
            App::flash('The file is removed. Nothing was imported.');
            throw new Redirect('/');
        }
        $busy = "$file.busy";
        if (!@rename($file, $busy)) {
            throw App::notFound(); // a second click
        }
        set_time_limit(0);
        ignore_user_abort(true);
        session_write_close();
        try {
            $import = new SiteImport($this->app, $busy);
            $done = $import->run($user, trim(App::post('name')), self::texts('people'), self::texts('libraries'), array_column($this->libraries((int) $user['id']), 'id'));
        } catch (\Throwable $e) {
            @rename($busy, $file);
            if (!$e instanceof NoteException) {
                throw $e;
            }
            http_response_code(422);
            $this->preview($id, $e->getMessage());
            return;
        }
        @unlink($busy);
        $this->app->render('import_done', ['title' => 'Imported'] + $done);
    }

    private static function texts(string $key): array
    {
        return array_map(trim(...), array_filter(is_array($_POST[$key] ?? null) ? $_POST[$key] : [], 'is_string'));
    }

    /** @return array{array,string} the user, and the file, which only its owner can open */
    private function mine(string $id): array
    {
        $user = $this->app->auth->requireUser();
        $file = $this->file($id, (int) $user['id']);
        return is_file($file) ? [$user, $file] : throw new HttpError(404, 'This file has been imported or removed. Files that wait for an answer are kept for a day.');
    }

    private function file(string $id, int $userId): string
    {
        return "{$this->app->dataDir}/imports/$userId-$id.zip";
    }

    /** Removes files that nobody came back for. */
    private function tidy(): void
    {
        foreach (glob("{$this->app->dataDir}/imports/*.zip*") ?: [] as $file) {
            if (filemtime($file) < time() - self::KEEP) {
                @unlink($file);
            }
        }
    }

    /** @return list<array> the rules libraries here that the user may use in a campaign */
    private function libraries(int $userId): array
    {
        return $this->app->db->all('SELECT w.id, w.slug, w.name FROM {worlds} w WHERE w.is_library = 1 AND w.deleted_at IS NULL AND (w.is_shared = 1 OR w.owner_id = ? OR EXISTS (SELECT 1 FROM {world_editors} e WHERE e.world_id = w.id AND e.user_id = ?)) ORDER BY w.name, w.id', [$userId, $userId]);
    }

    /** @return list<string> the usernames of the user and those they are in a campaign with */
    private function knownPeople(int $userId): array
    {
        return array_column($this->app->db->all('SELECT DISTINCT u.username FROM {members} a JOIN {members} b ON b.campaign_id = a.campaign_id JOIN {users} u ON u.id = b.user_id WHERE a.user_id = ? AND u.is_active = 1 ORDER BY u.username', [$userId]), 'username');
    }
}
