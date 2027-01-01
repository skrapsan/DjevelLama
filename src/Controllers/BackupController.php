<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\{App, Backup};
use DjevelLama\Http\Redirect;
use DjevelLama\Notes\NoteException;

/** Backups of the whole site, for administrators. */
final class BackupController extends Controller
{
    public function index(string $error = ''): void
    {
        $this->app->auth->requireAdmin();
        $s = $this->app->settings;
        $this->app->render('backups', ['title' => 'Backups', 'backups' => $this->app->backup->all(), 'every' => (int) $s->get('backup_every'), 'keep' => (int) ($s->get('backup_keep') ?: 7),
            'problem' => $s->get('backup_error'), 'tried' => (int) $s->get('backup_tried'), 'error' => $error]);
    }

    public function change(): void
    {
        $this->app->auth->requireAdmin();
        if (App::post('action') === 'schedule') {
            $every = (int) App::post('every');
            $this->app->settings->set('backup_every', (string) (isset(Backup::EVERY[$every]) ? $every : 0));
            $this->app->settings->set('backup_keep', (string) max(1, min(60, (int) App::post('keep'))));
            if (!isset(Backup::EVERY[$every]) || $every === 0) {
                $this->app->settings->set('backup_error', '');
            }
            App::flash($every ? 'Saved. The next backup is made soon after somebody opens a page.' : 'Saved. Backups are only made when you ask for one.');
            throw new Redirect('/admin/backups');
        }
        set_time_limit(0);
        ignore_user_abort(true);
        session_write_close();
        try {
            $this->app->backup->make();
        } catch (NoteException $e) {
            http_response_code(422);
            $this->index($e->getMessage());
            return;
        }
        throw new Redirect('/admin/backups#list');
    }

    public function one(string $id): void
    {
        $me = $this->app->auth->requireAdmin();
        $file = $this->app->backup->file($id);
        if (!is_file($file)) {
            throw App::notFound();
        }
        if (App::post('action') === 'delete') {
            @unlink($file);
            App::flash('The backup is deleted.');
            throw new Redirect('/admin/backups');
        }
        try {
            $this->app->auth->mustConfirm($me, App::post('password'));
        } catch (NoteException $e) {
            http_response_code(422);
            $this->index($e->getMessage());
            return;
        }
        set_time_limit(0);
        session_write_close();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="djevellama-backup-' . substr($id, 0, 15) . '.zip"');
        header('Content-Length: ' . filesize($file));
        readfile($file);
    }
}
