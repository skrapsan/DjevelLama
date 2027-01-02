<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\{App, ThemePackages, Themes};
use DjevelLama\Http\Redirect;
use DjevelLama\Notes\{ImageStore, NoteException};

/** Themes that administrators install from a file. The page always has the plain look, so a theme that hides everything can be removed. */
final class ThemePackageController extends Controller
{
    public function index(string $error = ''): void
    {
        $this->app->auth->requireAdmin();
        $used = [];
        foreach (['worlds', 'campaigns', 'users'] as $table) {
            foreach ($this->app->db->all("SELECT theme, COUNT(*) AS n FROM {{$table}} WHERE theme LIKE 'pack:%' GROUP BY theme") as $x) {
                $used[$x['theme']][$table] = (int) $x['n'];
            }
        }
        $this->app->render('theme_packages', ['title' => 'Theme packages', 'theme' => '', 'error' => $error, 'packages' => $this->app->packages->all(), 'used' => $used, 'most' => intdiv(min(ThemePackages::MOST, ImageStore::uploadLimit()), 1 << 20)]);
    }

    public function install(): void
    {
        $this->app->auth->requireAdmin();
        $file = $_FILES['file'] ?? null;
        $error = is_array($file) && is_int($file['error']) ? $file['error'] : UPLOAD_ERR_INI_SIZE;
        try {
            if ($error !== UPLOAD_ERR_OK) {
                throw new NoteException(match ($error) {
                    UPLOAD_ERR_NO_FILE => 'Choose a file first.',
                    UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The file is too large for this server.',
                    default => 'The file did not arrive in one piece. Try again.',
                });
            }
            $id = $this->app->packages->install($file['tmp_name'], (string) $file['name'], App::post('replace') === '1');
        } catch (NoteException $e) {
            http_response_code(422);
            $this->index($e->getMessage());
            return;
        }
        App::flash("Installed “{$this->app->packages->get($id)['name']}”. It can now be chosen wherever a theme is chosen.");
        throw new Redirect('/admin/themes');
    }

    public function remove(string $id): void
    {
        $this->app->auth->requireAdmin();
        $t = $this->app->packages->get($id) ?? throw App::notFound();
        foreach (['worlds', 'campaigns', 'users'] as $table) {
            $this->app->db->run("UPDATE {{$table}} SET theme = NULL WHERE theme = ?", ["pack:$id"]);
        }
        if ($this->app->settings->get('theme') === "pack:$id") {
            $this->app->settings->set('theme', Themes::PLAIN);
        }
        $this->app->packages->remove($id);
        App::flash("Removed “{$t['name']}”.");
        throw new Redirect('/admin/themes');
    }

    public function example(string $id): void
    {
        $this->app->auth->requireAdmin();
        ThemePackages::example(Themes::valid($id) ? $id : throw App::notFound())->send("$id.zip");
    }

    /** The style sheet, fonts and pictures. Anyone can fetch them, since the login page can have the theme. */
    public function file(string $id, string $name): void
    {
        [$file, $kind] = $this->app->packages->file($id, $name) ?? throw App::notFound();
        $this->keep($name !== 'css' || App::query('v') === $this->app->packages->get($id)['version']);
        header("Content-Type: $kind");
        header('Content-Length: ' . filesize($file));
        readfile($file);
    }
}
