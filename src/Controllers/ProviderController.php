<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\{App, Providers};
use DjevelLama\Http\{HttpError, Redirect};
use DjevelLama\Notes\NoteException;

/** Login with Google and Discord. Nobody new gets in without an invite or an administrator's approval. */
final class ProviderController extends Controller
{
    public function start(string $id): void
    {
        $this->mustBeOn($id);
        $invite = preg_match('/^[a-f0-9]{48}$/D', App::query('invite')) ? App::query('invite') : '';
        if ($this->app->auth->user()) {
            throw new Redirect($invite === '' ? '/' : "/invite/$invite");
        }
        $site = $this->app->settings->get('site_url');
        if ($this->siteUrl() !== $site) {
            // The answer goes to the saved address, and the session must be there too.
            if (App::query('moved') !== '') {
                throw new HttpError(400, "Open the site at $site and log in there.");
            }
            throw new Redirect("$site/login/$id?moved=1" . ($invite === '' ? '' : "&invite=$invite"), true);
        }
        throw new Redirect($this->app->providers->start($id, ['invite' => $invite]), true);
    }

    public function back(string $id): void
    {
        $this->mustBeOn($id);
        if (!$this->app->auth->allows("provider|{$_SERVER['REMOTE_ADDR']}", 40)) {
            throw new HttpError(429, 'Too many attempts. Wait 15 minutes and try again.');
        }
        $me = $this->app->auth->user();
        try {
            [$who, $purpose] = $this->app->providers->finish($id, App::query('state'), App::query('code'));
            if (isset($purpose['connect'])) {
                if ($me === null || (int) $me['id'] !== $purpose['connect']) {
                    throw new NoteException('You were logged out on the way. Log in and try again.');
                }
                $this->app->identities->connect($me, $who);
                App::flash('You can now log in with ' . Providers::NAMES[$id] . '.');
                throw new Redirect('/account');
            }
            $this->logIn($who, $purpose['invite'] ?? '');
        } catch (NoteException $e) {
            App::flash($e->getMessage());
            throw new Redirect($me ? '/account' : '/login');
        }
    }

    /** Someone Google or Discord has vouched for, who has no account here yet. */
    public function welcomeForm(string $error = ''): void
    {
        [$who, $invite] = $this->newcomer();
        $name = mb_substr(trim(preg_replace('/[^\p{L}\p{N} ._-]+/u', '', $who['name']) ?? '', ' ._-'), 0, 40);
        $this->app->render('welcome', ['title' => 'Choose a username', 'error' => $error, 'who' => $who, 'invite' => $invite, 'provider' => Providers::NAMES[$who['provider']],
            'username' => $error === '' ? $name : App::post('username')]);
    }

    public function welcome(): void
    {
        [$who, $invite] = $this->newcomer();
        $db = $this->app->db;
        try {
            if ($invite === null) {
                $this->app->signUps->askWith($who, App::post('username'), self::message());
                unset($_SESSION['newcomer']);
                App::flash('An administrator will look at your request, and you will get an email when it has been approved.');
                throw new Redirect('/login');
            }
            $user = $db->transaction(function () use ($db, $who, $invite): array {
                $user = $this->app->auth->addUser($this->app->auth->checkUsername(App::post('username')), '', email: $who['email']);
                $this->app->identities->add((int) $user['id'], $who);
                $db->run('INSERT INTO {members} (campaign_id, user_id, role) VALUES (?,?,?)', [$invite['campaign_id'], $user['id'], $invite['role']]);
                return $user;
            });
        } catch (NoteException $e) {
            http_response_code(422);
            $this->welcomeForm($e->getMessage());
            return;
        } catch (\PDOException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }
            unset($_SESSION['newcomer']);
            App::flash('That username, email address or login was taken a moment ago. Try again.');
            throw new Redirect('/login');
        }
        $this->app->auth->login($user);
        throw new Redirect('/c/' . $invite['slug']);
    }

    /** From the account page. */
    public function change(string $id): void
    {
        $u = $this->app->auth->requireUser();
        if (!$this->app->auth->allows("password|{$u['id']}", 10)) {
            throw new HttpError(429, 'Too many attempts. Wait 15 minutes and try again.');
        }
        try {
            $this->app->auth->mustConfirm($u, App::post('current'));
            if (App::post('action') === 'disconnect') {
                $this->app->identities->disconnect($u, $id);
                App::flash('Disconnected ' . Providers::NAMES[$id] . '.');
                throw new Redirect('/account');
            }
        } catch (NoteException $e) {
            App::flash($e->getMessage());
            throw new Redirect('/account');
        }
        $this->mustBeOn($id);
        if ($this->siteUrl() !== $this->app->settings->get('site_url')) {
            throw new HttpError(400, 'Open the site at ' . $this->app->settings->get('site_url') . ' and connect it there.');
        }
        throw new Redirect($this->app->providers->start($id, ['connect' => (int) $u['id']]), true);
    }

    public function keys(string $id): void
    {
        $this->app->auth->requireAdmin();
        $settings = $this->app->settings;
        $name = Providers::NAMES[$id];
        if (App::post('action') === 'off') {
            $settings->set("{$id}_id", '');
            $settings->set("{$id}_secret", '');
            App::flash("Login with $name is off, and its keys are deleted. People who only use $name need a new password from you.");
            throw new Redirect('/admin');
        }
        $client = trim(App::post('client_id'));
        $secret = trim(App::post('client_secret'));
        if ($secret === '' && $client === $settings->get("{$id}_id")) {
            $secret = $settings->get("{$id}_secret");
        }
        if (!preg_match('/^[\x21-\x7e]{5,200}$/D', $client) || !preg_match('/^[\x21-\x7e]{5,200}$/D', $secret)) {
            App::flash("Copy both the client ID and the client secret from $name.");
            throw new Redirect('/admin');
        }
        $settings->set('site_url', $this->siteUrl());
        $settings->set("{$id}_secret", $secret);
        $settings->set("{$id}_id", $client);
        App::flash("Login with $name is on. Try it by connecting $name on your account page.");
        throw new Redirect('/admin');
    }

    private function logIn(array $who, string $invite): never
    {
        $name = Providers::NAMES[$who['provider']];
        $user = $this->app->identities->user($who);
        if ($user !== null) {
            if (!$user['is_active']) {
                throw new NoteException('This account has been disabled.');
            }
            $this->app->auth->login($user);
            throw new Redirect($invite === '' ? '/?login=done' : "/invite/$invite");
        }
        // Never connected by the address alone, since the two may belong to different people.
        if ($who['email'] !== null && $this->app->db->value('SELECT 1 FROM {users} WHERE email = ?', [$who['email']])) {
            throw new NoteException("An account here already uses {$who['email']}. Log in with its password, and connect $name on your account page. After that you can log in with $name.");
        }
        if ($this->app->signUps->isWaiting($who)) {
            throw new NoteException('Your account is waiting for an administrator to approve it. You will get an email when it is ready.');
        }
        if ($invite === '' && !$this->app->signUps->isOpen()) {
            throw new NoteException("No account here is connected to that $name account. If you have one, log in with your password and connect $name on your account page. If you are new, open the invite link from your game master.");
        }
        if ($invite === '' && $who['email'] === null) {
            throw new NoteException("Your $name account has no confirmed email address. Confirm it at $name first, or ask for an account with a password instead.");
        }
        $_SESSION['newcomer'] = ['who' => $who, 'invite' => $invite, 'at' => time()];
        throw new Redirect('/welcome');
    }

    /** @return array{array,?array} who it is, and the invite they came with */
    private function newcomer(): array
    {
        $n = $_SESSION['newcomer'] ?? null;
        if ($n === null || $n['at'] < time() - 3600 || $this->app->auth->user()) {
            throw new Redirect('/login');
        }
        if ($n['invite'] !== '') {
            return [$n['who'], $this->invite($n['invite'])];
        }
        if (!$this->app->signUps->isOpen()) {
            throw new Redirect('/login');
        }
        return [$n['who'], null];
    }

    private function mustBeOn(string $id): void
    {
        if (!isset($this->app->providers->on()[$id])) {
            throw App::notFound();
        }
    }
}
