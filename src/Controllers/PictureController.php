<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\Redirect;
use DjevelLama\Notes\{ImageCleaner, NoteException, WorldFiles};

/** Pictures of users, seen by the people they play with. */
final class PictureController extends Controller
{
    /** The browser makes the picture small before it is sent, so this is plenty. */
    public const MAX_BYTES = 1_000_000;

    public function show(string $id): void
    {
        $me = $this->app->auth->requireUser();
        $owner = $this->app->db->value('SELECT id FROM {users} WHERE picture = ?', [$id]) ?? throw App::notFound();
        if (!$me['is_admin'] && (int) $owner !== (int) $me['id'] && !$this->app->db->value('SELECT 1 FROM {members} a JOIN {members} b ON b.campaign_id = a.campaign_id
            WHERE a.user_id = ? AND b.user_id = ? LIMIT 1', [$me['id'], $owner])
            && !$this->app->db->value('SELECT 1 FROM (SELECT id AS world_id, owner_id AS user_id FROM {worlds} UNION SELECT * FROM {world_editors}) a
            JOIN (SELECT id AS world_id, owner_id AS user_id FROM {worlds} UNION SELECT * FROM {world_editors}) b ON b.world_id = a.world_id WHERE a.user_id = ? AND b.user_id = ? LIMIT 1', [$me['id'], $owner])) {
            throw App::notFound();
        }
        $file = $this->file($id);
        $info = is_file($file) ? @getimagesize($file) : false;
        if (!$info) {
            throw App::notFound();
        }
        $this->sendImage($file, $info['mime'], $id);
    }

    public function change(): void
    {
        $u = $this->app->auth->requireUser();
        if (App::post('action') === 'remove') {
            $this->replace($u, null);
            App::flash('Your picture has been removed.');
            throw new Redirect('/account');
        }
        try {
            $this->replace($u, $this->save($_FILES['image'] ?? null));
            App::flash('Your new picture is in place.');
        } catch (NoteException $e) {
            App::flash($e->getMessage());
        }
        throw new Redirect('/account');
    }

    /** For administrators, when a picture should not be there. */
    public function remove(string $userId): void
    {
        $this->app->auth->requireAdmin();
        $u = $this->app->db->one('SELECT * FROM {users} WHERE id = ?', [$userId]) ?? throw App::notFound();
        $this->replace($u, null);
        App::flash("Removed the picture of {$u['username']}.");
        throw new Redirect('/admin');
    }

    private function save(mixed $upload): string
    {
        $error = is_array($upload) && is_int($upload['error']) ? $upload['error'] : UPLOAD_ERR_INI_SIZE;
        if ($error === UPLOAD_ERR_NO_FILE) {
            throw new NoteException('Choose a picture first.');
        }
        if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($error === UPLOAD_ERR_OK && $upload['size'] > self::MAX_BYTES)) {
            throw new NoteException('The picture is too large. It can be up to 1 MB.');
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new NoteException('The picture did not arrive in one piece. Try again.');
        }
        $mime = @getimagesize($upload['tmp_name'])['mime'] ?? '';
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new NoteException('Only JPEG, PNG and WebP pictures can be used here.');
        }
        $id = bin2hex(random_bytes(12));
        WorldFiles::write($this->file($id), ImageCleaner::clean((string) file_get_contents($upload['tmp_name']), $mime));
        return $id;
    }

    private function replace(array $user, ?string $id): void
    {
        $this->app->db->run('UPDATE {users} SET picture = ? WHERE id = ?', [$id, $user['id']]);
        if ($user['picture'] !== null) {
            @unlink($this->file($user['picture']));
        }
    }

    private function file(string $id): string
    {
        return $this->app->dataDir . "/pictures/$id";
    }
}
