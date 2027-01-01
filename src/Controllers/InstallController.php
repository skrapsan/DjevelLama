<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\{App, Auth, Backup, Db, Migrator, Restore};
use DjevelLama\Http\Redirect;
use DjevelLama\Notes\{ImageStore, NoteException};

final class InstallController extends Controller
{
    public function __construct(App $app, private string $root)
    {
        parent::__construct($app);
    }

    public function form(string $error = ''): void
    {
        $this->app->render('install', ['title' => 'Install DjevelLama', 'checks' => $this->checks(), 'error' => $error, 'backups' => $this->backups(), 'most' => ImageController::megabytes(ImageStore::uploadLimit())], 'layout');
    }

    public function install(): void
    {
        if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            http_response_code(422);
            $this->form('The file is too large to upload here. Put it in data/backups with FTP instead, and reload this page.');
            return;
        }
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
        if (App::post('start') === 'backup') {
            $this->restore($conn, $db);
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
        $this->writeConfig($db);
        if ($user) {
            $auth->login($user);
        }
        App::flash($user ? 'DjevelLama is installed. Start by creating a campaign.' : 'DjevelLama is connected to your existing database. Log in with your old account.');
        throw new Redirect('/');
    }

    private function restore(Db $conn, array $db): void
    {
        set_time_limit(0);
        ignore_user_abort(true);
        $sent = $_FILES['file'] ?? null;
        try {
            if (in_array(App::post('backup'), $this->backups(), true)) {
                $file = "{$this->app->dataDir}/backups/" . App::post('backup');
            } elseif (is_array($sent) && $sent['error'] === UPLOAD_ERR_OK) {
                $file = $sent['tmp_name'];
            } else {
                throw new NoteException(is_array($sent) && in_array($sent['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'The file is too large to upload here. Put it in data/backups with FTP instead, and reload this page.' : 'Choose the backup to restore.');
            }
            $restore = new Restore($file, $this->app->dataDir);
            $user = $restore->administrator(App::post('username'), App::post('password'));
            $restore->run($conn, $this->siteUrl());
        } catch (NoteException $e) {
            http_response_code(422);
            $this->form($e->getMessage());
            return;
        }
        $this->writeConfig($db);
        new Auth($conn)->login($user);
        App::flash('The backup is restored. If the site has a new address, check email and login with Google and Discord under Administration.');
        throw new Redirect('/');
    }

    /** @return list<string> files that were put in data/backups, newest first */
    private function backups(): array
    {
        return array_reverse(array_map(basename(...), glob("{$this->app->dataDir}/backups/*.zip") ?: []));
    }

    private function writeConfig(array $db): void
    {
        $php = "<?php\n// Written by the installer. Keep this file private.\nreturn " . var_export(['db' => $db], true) . ";\n";
        if (file_put_contents($this->root . '/config/config.php', $php, LOCK_EX) === false) {
            throw new \RuntimeException('config/config.php could not be written.');
        }
        @chmod($this->root . '/config/config.php', 0640);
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
