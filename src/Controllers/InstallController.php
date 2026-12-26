<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\{App, Auth, Db, Migrator};
use DjevelLama\Http\Redirect;
use DjevelLama\Notes\NoteException;

final class InstallController
{
    public function __construct(private App $app, private string $root)
    {
    }

    public function form(string $error = ''): void
    {
        $this->app->render('install', ['title' => 'Install DjevelLama', 'checks' => $this->checks(), 'error' => $error], 'layout');
    }

    public function install(): void
    {
        if (in_array(false, $this->checks(), true)) {
            $this->form('Fix the requirements marked below first.');
            return;
        }
        $db = [
            'host' => trim(App::post('db_host')) ?: 'localhost', 'port' => 3306, 'name' => trim(App::post('db_name')),
            'user' => trim(App::post('db_user')), 'password' => App::post('db_password'), 'prefix' => trim(App::post('db_prefix')),
        ];
        if (preg_match('/^([^:]+):(\d+)$/', $db['host'], $m)) {
            [$db['host'], $db['port']] = [$m[1], (int) $m[2]];
        }
        if (!preg_match('/^[a-z0-9_]{0,20}$/i', $db['prefix']) || !preg_match('/^[^;=\s]+$/', $db['host'] . $db['name'])) {
            $this->form('Check the database host, name and prefix. The prefix may only use letters, digits and underscores.');
            return;
        }
        try {
            $conn = new Db($db);
        } catch (\PDOException $e) {
            $this->form('Could not connect to the database. It answered: ' . $e->getMessage());
            return;
        }
        @unlink($this->app->dataDir . '/.schema');
        (new Migrator($conn, $this->app->dataDir))->migrateIfNeeded();
        $auth = new Auth($conn);
        $user = null;
        if (!$conn->value('SELECT 1 FROM {users} WHERE is_admin = 1 LIMIT 1')) {
            try {
                $user = $auth->createUser(App::post('username'), App::post('password'), true);
            } catch (NoteException $e) {
                $this->form($e->getMessage());
                return;
            }
        }
        $php = "<?php\n// Written by the installer. Keep this file private.\nreturn " . var_export(['db' => $db], true) . ";\n";
        if (file_put_contents($this->root . '/config/config.php', $php, LOCK_EX) === false) {
            throw new \RuntimeException('config/config.php could not be written.');
        }
        @chmod($this->root . '/config/config.php', 0640);
        if ($user) {
            $auth->login($user);
        }
        App::flash($user ? 'DjevelLama is installed. Start by creating a campaign.' : 'DjevelLama is connected to your existing database. Log in with your old account.');
        throw new Redirect('/');
    }

    private function checks(): array
    {
        return [
            'PHP 8.5 or newer (this server has ' . PHP_VERSION . ')' => PHP_VERSION_ID >= 80500,
            'PHP extension pdo_mysql' => extension_loaded('pdo_mysql'),
            'PHP extension mbstring' => extension_loaded('mbstring'),
            'The data folder is writable' => is_writable($this->app->dataDir),
            'The config folder is writable' => is_writable($this->root . '/config'),
        ];
    }
}
