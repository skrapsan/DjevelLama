<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\Redirect;
use DjevelLama\Notes\{NoteException, Types};

/** The fields notes have in each game system. Shared by the campaigns of a world, like its templates. */
final class FieldController extends Controller
{
    private const SPARE = 2;

    public function index(string $slug, string $error = ''): void
    {
        $c = $this->campaignAsGm($slug);
        // Not which campaigns, since game masters may not know about each other's.
        $this->app->render('fields', ['title' => 'Fields', 'ctx' => $c, 'sets' => $this->app->fields->sets($c), 'used' => $this->app->fields->used(['id' => 0] + $c),
            'mine' => $this->app->fields->used($c), 'error' => $error]);
    }

    public function create(string $slug): void
    {
        $c = $this->campaignAsGm($slug);
        try {
            $id = $this->app->fields->create($c, App::post('name'), App::post('copy'));
        } catch (NoteException $e) {
            http_response_code(422);
            $this->index($slug, $e->getMessage());
            return;
        }
        App::flash('Your set is ready. Choose a type to change its fields.');
        throw new Redirect("/$slug/fields/$id");
    }

    public function show(string $slug, string $id, string $error = ''): void
    {
        $c = $this->campaignAsGm($slug);
        $set = $this->set($c, $id);
        $this->app->render('field_set', ['title' => $set['name'], 'ctx' => $c, 'id' => $id, 'set' => $set, 'error' => $error]);
    }

    public function update(string $slug, string $id): void
    {
        $c = $this->campaignAsGm($slug);
        $set = $this->set($c, $id);
        if (App::post('action') === 'totals') {
            try {
                $this->app->fields->saveTotals($c, $id, array_filter((array) ($_POST['total'] ?? []), 'is_string'), App::post('hash'));
            } catch (NoteException $e) {
                http_response_code(422);
                $this->show($slug, $id, $e->getMessage());
                return;
            }
            App::flash('Saved what encounters add up.');
            throw new Redirect("/$slug/fields/$id");
        }
        if (!$set['own']) {
            throw App::notFound();
        }
        $delete = App::post('action') === 'delete';
        try {
            $delete ? $this->app->fields->delete($c, $id) : $this->app->fields->rename($c, $id, App::post('name'), App::post('hash'));
        } catch (NoteException $e) {
            http_response_code(422);
            $this->show($slug, $id, $e->getMessage());
            return;
        }
        App::flash($delete ? 'Deleted the set. What you wrote in its fields is still in the notes.' : 'Renamed the set.');
        throw new Redirect("/$slug/fields" . ($delete ? '' : "/$id"));
    }

    public function form(string $slug, string $id, string $type): void
    {
        $c = $this->campaignAsGm($slug);
        $set = $this->set($c, $id);
        $groups = array_map(fn ($g) => ['fields' => implode("\n", $g['fields'])] + $g, Types::valid($type) ? $set['types'][$type] ?? [] : throw App::notFound());
        $this->edit($c, $id, $type, $groups, $set['hash'], '');
    }

    public function save(string $slug, string $id, string $type): void
    {
        $c = $this->campaignAsGm($slug);
        $this->set($c, $id);
        if (!Types::valid($type)) {
            throw App::notFound();
        }
        $reset = App::post('action') === 'reset';
        $groups = [];
        foreach (array_slice(is_array($_POST['group'] ?? null) ? $_POST['group'] : [], 0, 50) as $g) {
            $text = fn (string $k): string => is_array($g) && is_string($g[$k] ?? null) ? $g[$k] : '';
            $groups[] = ['name' => $text('name'), 'open' => $text('open') === '1', 'fields' => $text('fields')];
        }
        try {
            $this->app->fields->saveType($c, $id, $type, $reset ? null : $groups, App::post('hash'));
        } catch (NoteException $e) {
            http_response_code(422);
            $this->edit($c, $id, $type, array_values(array_filter($groups, fn ($g) => trim($g['name'] . $g['fields']) !== '')), App::post('hash'), $e->getMessage());
            return;
        }
        App::flash($reset ? 'The ready-made fields are back.' : 'Fields saved.');
        throw new Redirect("/$slug/fields/$id");
    }

    private function edit(array $c, string $id, string $type, array $groups, string $hash, string $error): void
    {
        $set = $this->set($c, $id);
        $this->app->render('field_form', ['title' => 'Fields for ' . Types::plural($type), 'ctx' => $c, 'id' => $id, 'of' => $type, 'set' => $set, 'hash' => $hash, 'error' => $error,
            'groups' => [...$groups, ...array_fill(0, self::SPARE, ['name' => '', 'open' => false, 'fields' => ''])]]);
    }

    private function set(array $c, string $id): array
    {
        return $this->app->fields->sets($c)[$id] ?? throw App::notFound();
    }
}
