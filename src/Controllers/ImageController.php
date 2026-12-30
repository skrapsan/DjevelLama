<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\Redirect;
use DjevelLama\Notes\{ImageStore, NoteException};

final class ImageController extends Controller
{
    public function index(string $slug): void
    {
        $c = $this->campaignAsGm($slug);
        $images = array_map(fn ($i) => $i + ['uses' => array_column($this->app->images->uses($c, $i), null, 'uid')], $this->app->images->all($c));
        $this->app->render('images', ['title' => 'Images', 'ctx' => $c, 'images' => $images, 'maxBytes' => ImageStore::maxBytes()]);
    }

    public function show(string $slug, string $uid): void
    {
        $c = $this->campaign($slug);
        $image = $this->app->images->findVisible($c, $c['viewer'], $uid) ?? throw App::notFound();
        $file = $this->app->images->file($c, $image);
        if (!is_file($file)) {
            throw App::notFound();
        }
        $this->sendImage($file, $image['mime'], $uid);
    }

    public function upload(string $slug): void
    {
        $c = $this->campaignAsGm($slug);
        $file = $_FILES['image'] ?? null;
        $name = null;
        try {
            $error = is_array($file) && is_int($file['error']) ? $file['error'] : UPLOAD_ERR_INI_SIZE;
            if ($error !== UPLOAD_ERR_OK) {
                throw new NoteException(match ($error) {
                    UPLOAD_ERR_NO_FILE => 'Choose a picture first.',
                    UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The picture is too large. This server accepts up to ' . self::megabytes(ImageStore::maxBytes()) . '.',
                    default => 'The picture did not arrive in one piece. Try again.',
                });
            }
            $name = $this->app->images->add($c, $file['tmp_name'], $file['name'], App::post('scope') === 'campaign' && !$c['is_world']);
            $message = "Added {$name}.";
        } catch (NoteException $e) {
            $message = $e->getMessage();
        }
        if (App::post('json') !== '') {
            http_response_code($name === null ? 422 : 200);
            header('Content-Type: application/json');
            echo json_encode(['name' => $name, 'message' => $message], JSON_THROW_ON_ERROR);
            return;
        }
        App::flash($message);
        throw new Redirect("/$slug/images");
    }

    public function delete(string $slug, string $uid): void
    {
        $c = $this->campaignAsGm($slug);
        $image = $this->app->images->find($c, $uid) ?? throw App::notFound();
        $this->app->images->delete($c, $image);
        App::flash("Deleted {$image['name']}. You can restore it from the trash.");
        throw new Redirect("/$slug/images");
    }

    public static function megabytes(int $bytes): string
    {
        return rtrim(rtrim(number_format($bytes / 1048576, 1), '0'), '.') . ' MB';
    }
}
