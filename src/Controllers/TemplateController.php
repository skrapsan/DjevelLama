<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\Redirect;
use DjevelLama\Notes\{NoteException, Types};

/** The text new notes start with, one for each type. Shared by the campaigns of a world, like its files. */
final class TemplateController extends Controller
{
    public function index(string $slug): void
    {
        $c = $this->campaignAsGm($slug);
        $all = [];
        foreach (array_keys(Types::ALL) as $type) {
            $all[$type] = $this->app->templates->get($c, $type);
        }
        $this->app->render('templates', ['title' => 'Templates', 'ctx' => $c, 'templates' => $all]);
    }

    public function form(string $slug, string $type): void
    {
        $c = $this->campaignAsGm($slug);
        $this->show($c, $type, Types::valid($type) ? $this->app->templates->get($c, $type) : throw App::notFound());
    }

    public function save(string $slug, string $type): void
    {
        $c = $this->campaignAsGm($slug);
        if (!Types::valid($type)) {
            throw App::notFound();
        }
        $in = ['body' => App::post('body'), 'properties' => App::post('properties'), 'tags' => App::post('tags')];
        $reset = App::post('action') === 'reset';
        try {
            $this->app->templates->save($c, $type, $reset ? null : $in, App::post('hash'));
        } catch (NoteException $e) {
            http_response_code(422);
            $this->show($c, $type, ['error' => $e->getMessage(), 'hash' => App::post('hash')] + $in + $this->app->templates->get($c, $type));
            return;
        }
        App::flash($reset ? 'The built-in template is back.' : 'Template saved. New notes of this type start with it.');
        throw new Redirect("/c/$slug/templates");
    }

    private function show(array $c, string $type, array $in): void
    {
        $this->app->render('template_form', ['title' => 'Template for ' . Types::plural($type), 'ctx' => $c, 'of' => $type, 'in' => $in]);
    }
}
