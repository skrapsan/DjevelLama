<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\Redirect;
use DjevelLama\Notes\NoteException;

/** The to-do lists beside every page. Scripts ask for the panel alone, so that nobody loses what they are writing on the page. */
final class TodoController extends Controller
{
    public function change(): void
    {
        $me = $this->app->auth->requireUser();
        $where = App::post('where');
        $c = $where === '' ? null : $this->campaign($where);
        if (App::post('list') === 'shared') {
            if ($c === null || !self::shares($c)) {
                throw App::notFound();
            }
            $list = ['campaign_id' => (int) $c['id']];
        } else {
            $list = ['user_id' => (int) $me['id']];
        }
        $problem = '';
        try {
            match (true) {
                isset($_POST['open']) => $this->app->db->run('UPDATE {users} SET todo_open = ? WHERE id = ?', [(int) (App::post('open') === '1'), $me['id']]),
                isset($_POST['done']) => $this->app->todo->mark($list, App::post('done'), true),
                isset($_POST['undone']) => $this->app->todo->mark($list, App::post('undone'), false),
                isset($_POST['save']) => $this->app->todo->write($list, App::post('save'), is_array($_POST['body'] ?? null) && is_string($_POST['body'][App::post('save')] ?? null) ? $_POST['body'][App::post('save')] : ''),
                isset($_POST['up']) => $this->app->todo->move($list, App::post('up'), 'up'),
                isset($_POST['down']) => $this->app->todo->move($list, App::post('down'), 'down'),
                isset($_POST['move']) => $this->app->todo->move($list, App::post('move'), App::post('before')),
                isset($_POST['remove']) => $this->app->todo->remove($list, App::post('remove')),
                isset($_POST['clear']) => $this->app->todo->clear($list),
                default => $this->app->todo->add($list, App::post('text')),
            };
        } catch (NoteException $e) {
            $problem = $e->getMessage();
        }
        if (App::post('panel') === '1') {
            $this->app->todoPanel($c, $problem);
            return;
        }
        if ($problem !== '') {
            App::flash($problem);
        }
        // Back to the page. Its address is not in the form, since pages that hide something must be the same whatever the address.
        $from = parse_url($_SERVER['HTTP_REFERER'] ?? '') ?: [];
        $back = substr(($from['path'] ?? '') . (isset($from['query']) ? "?{$from['query']}" : ''), strlen(App::$base));
        throw new Redirect(preg_match('#^/(?!/)[\w/?=&%.+\[\]-]*$#D', $back) ? $back : '/');
    }

    /** Whether someone sees the list that the game masters share. It is hidden while they see the campaign as a player does. */
    public static function shares(array $c): bool
    {
        return !$c['is_world'] && !$c['is_library'] && $c['is_gm'] && $c['view_as'] === null;
    }
}
