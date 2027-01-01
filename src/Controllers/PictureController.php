<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\{HttpError, Redirect};
use DjevelLama\Notes\{ImageCleaner, NoteException, WorldFiles};

/** Pictures of users, seen by the people they play with, and of campaigns and worlds. */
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
        $this->send($id);
    }

    /** The picture of a campaign or a world, for its members, and for anyone when it is in a public wiki. */
    public function logo(string $id): void
    {
        $db = $this->app->db;
        $me = $this->app->auth->user();
        [$user, $admin] = [(int) ($me['id'] ?? 0), (int) ($me['is_admin'] ?? 0)];
        $db->value("SELECT 1 FROM {worlds} w WHERE w.picture = ? AND w.deleted_at IS NULL AND (w.wiki_on = 1 OR ? = 1 OR w.owner_id = ? OR EXISTS (SELECT 1 FROM {world_editors} x WHERE x.world_id = w.id AND x.user_id = ?)
                OR EXISTS (SELECT 1 FROM {members} m JOIN {campaigns} c ON c.id = m.campaign_id WHERE c.world_id = w.id AND m.user_id = ?))", [$id, $admin, $user, $user, $user])
            ?? $db->value("SELECT 1 FROM {campaigns} c JOIN {worlds} w ON w.id = c.world_id WHERE c.picture = ? AND w.deleted_at IS NULL AND (? = 1 OR EXISTS (SELECT 1 FROM {members} m WHERE m.campaign_id = c.id AND m.user_id = ?)
                OR (w.wiki_on = 1 AND EXISTS (SELECT 1 FROM {notes} n JOIN {public_reveals} p ON p.note_uid = n.uid AND p.campaign_id = n.campaign_id AND p.secret_key = '' WHERE n.campaign_id = c.id)))", [$id, $admin, $user])
            ?? throw App::notFound();
        $this->send($id);
    }

    /** For the game master of a campaign, or the owner of a world. */
    public function changeLogo(string $where): void
    {
        $c = $this->campaignAsGm($where);
        if (!in_array($c['role'], ['gm', 'owner'], true)) {
            throw new HttpError(403, $c['is_library'] ? 'Only the owner of the library can change this.' : ($c['is_world'] ? 'Only the owner of the world can change this.' : 'Only the game master can change this.'));
        }
        [$table, $row] = $c['is_world'] ? ['worlds', ['id' => $c['world_id']] + $c] : ['campaigns', $c];
        $this->handle($row, $table);
        throw new Redirect("/$where/settings");
    }

    private function send(string $id): void
    {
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
        $this->handle($u, 'users');
        throw new Redirect('/account');
    }

    /** For administrators, when a picture should not be there. */
    public function remove(string $userId): void
    {
        $this->app->auth->requireAdmin();
        $u = $this->app->db->one('SELECT * FROM {users} WHERE id = ?', [$userId]) ?? throw App::notFound();
        $this->replace($u, null, 'users');
        App::flash("Removed the picture of {$u['username']}.");
        throw new Redirect('/admin');
    }

    /** Changes or removes a picture, as the form asks. */
    private function handle(array $row, string $table): void
    {
        try {
            $remove = App::post('action') === 'remove';
            $this->replace($row, $remove ? null : $this->save($_FILES['image'] ?? null), $table);
            App::flash($remove ? 'The picture has been removed.' : 'The new picture is in place.');
        } catch (NoteException $e) {
            App::flash($e->getMessage());
        }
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

    private function replace(array $row, ?string $id, string $table): void
    {
        $this->app->db->run("UPDATE {{$table}} SET picture = ? WHERE id = ?", [$id, $row['id']]);
        if ($row['picture'] !== null) {
            @unlink($this->file($row['picture']));
        }
    }

    private function file(string $id): string
    {
        return $this->app->dataDir . "/pictures/$id";
    }
}
