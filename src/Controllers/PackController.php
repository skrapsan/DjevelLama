<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\{App, ContentPack};
use DjevelLama\Http\{HttpError, Redirect};
use DjevelLama\Notes\{ImageStore, NoteException, WorldFiles};

/** Content packs for a world or a library: make one, or upload one, see what is in it, and choose what to add. */
final class PackController extends Controller
{
    public function index(string $where, string $error = '', string $about = ''): void
    {
        $c = $this->campaignAsGm($where);
        $this->app->render('packs', ['title' => 'Content packs', 'ctx' => $c, 'contents' => new ContentPack($this->app, $c)->contents(), 'error' => $error, 'about' => $about, 'most' => intdiv(ImageStore::uploadLimit(), 1 << 20)]);
    }

    public function make(string $where): void
    {
        $c = $this->campaignAsGm($where);
        try {
            $zip = new ContentPack($this->app, $c)->make(array_values(array_filter((array) ($_POST['take'] ?? []), is_string(...))), App::post('name'), App::post('about'), App::post('author'));
        } catch (NoteException $e) {
            http_response_code(422);
            $this->index($where, $e->getMessage(), 'make');
            return;
        }
        session_write_close();
        $zip->send((trim(substr(preg_replace('/[^a-z0-9]+/', '-', mb_strtolower(App::post('name'))) ?? '', 0, 60), '-') ?: 'content') . '-pack.zip');
    }

    public function upload(string $where): void
    {
        $c = $this->campaignAsGm($where);
        $this->tidyImports();
        try {
            $file = self::sentFile('The file is too large for this server. Make a pack with fewer things in it.');
            new ContentPack($this->app, $c)->plan($file['tmp_name']);
            $id = bin2hex(random_bytes(12));
            WorldFiles::ensureDir(dirname($this->file($c, $id)));
            if (!move_uploaded_file($file['tmp_name'], $this->file($c, $id))) {
                throw new NoteException('The server could not keep the file. Check free space and write permissions for data/.');
            }
        } catch (NoteException $e) {
            http_response_code(422);
            $this->index($where, $e->getMessage(), 'import');
            return;
        }
        throw new Redirect("/$where/packs/$id");
    }

    public function preview(string $where, string $id, string $error = ''): void
    {
        $c = $this->campaignAsGm($where);
        $plan = $this->plan($c, $id);
        $this->app->render('pack_plan', ['title' => "Add from {$plan['name']}", 'ctx' => $c, 'id' => $id, 'plan' => $plan, 'error' => $error]);
    }

    public function add(string $where, string $id): void
    {
        $c = $this->campaignAsGm($where);
        $plan = $this->plan($c, $id);
        if (App::post('action') === 'cancel') {
            @unlink($this->file($c, $id));
            App::flash('The file is removed. Nothing was added.');
            throw new Redirect("/$where/packs");
        }
        if (App::post('state') !== $plan['state']) {
            http_response_code(422);
            $this->preview($where, $id, 'Something here was changed after you opened this page, so nothing was added. Look through it again.');
            return;
        }
        [$n, $wrong] = new ContentPack($this->app, $c)->run($plan, is_array($_POST['do'] ?? null) ? $_POST['do'] : []);
        if ($wrong) {
            http_response_code(422);
            $this->preview($where, $id, ($n ? "Added $n from the pack, but not all. " : 'Nothing was added. ') . implode(' ', $wrong));
            return;
        }
        if ($n === 0) {
            http_response_code(422);
            $this->preview($where, $id, 'Nothing is chosen. Choose what to add, or cancel.');
            return;
        }
        @unlink($this->file($c, $id));
        App::flash(($n === 1 ? 'Added 1 thing' : "Added $n things") . " from {$plan['name']}.");
        throw new Redirect("/$where/packs");
    }

    private function plan(array $c, string $id): array
    {
        $file = $this->file($c, $id);
        if (!is_file($file)) {
            throw new HttpError(404, 'This pack has been added or removed. Files that wait for an answer are kept for a day.');
        }
        try {
            return new ContentPack($this->app, $c)->plan($file);
        } catch (NoteException $e) {
            throw new HttpError(422, $e->getMessage());
        }
    }

    /** Only the one who uploaded it, and only for the same world. */
    private function file(array $c, string $id): string
    {
        return "{$this->app->dataDir}/imports/pack-{$this->app->auth->requireUser()['id']}-{$c['world_id']}-$id.zip";
    }
}
