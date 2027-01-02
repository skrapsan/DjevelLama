<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Http\{HttpError, Redirect};
use DjevelLama\Notes\NoteException;

final class AccountController extends Controller
{
    public function loginForm(string $error = ''): void
    {
        if ($this->app->auth->user()) {
            throw new Redirect('/');
        }
        if (App::query('cookies') === 'off') {
            $error = 'Your browser did not keep you logged in. Allow cookies for this site and try again.';
        }
        $this->app->render('login', ['wikis' => $this->wikis(), 'title' => 'Log in', 'error' => $error, 'mail' => $this->app->mail->isOn(), 'signUp' => $this->app->signUps->isOpen(), 'providers' => $this->app->providers->on()]);
    }

    public function login(): void
    {
        $error = 'That username and password do not match an account.';
        try {
            if ($this->app->auth->attempt(trim(App::post('username')), App::post('password'))) {
                throw new Redirect('/?login=done');
            }
        } catch (NoteException $e) {
            $error = $e->getMessage();
        }
        http_response_code(422);
        $this->app->render('login', ['wikis' => $this->wikis(), 'title' => 'Log in', 'error' => $error, 'mail' => $this->app->mail->isOn(), 'signUp' => $this->app->signUps->isOpen(), 'providers' => $this->app->providers->on()]);
    }

    public function logout(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
        throw new Redirect('/login');
    }

    public function account(string $error = ''): void
    {
        $u = $this->app->auth->requireUser();
        App::allowForms($this->app->providers->origins());
        $this->app->render('account', ['connected' => $this->app->identities->of((int) $u['id']), 'providers' => $this->app->providers->on(), 'title' => 'Your account', 'error' => $error, 'mail' => $this->app->mail->isOn()]);
    }

    public function changePassword(): void
    {
        $u = $this->app->auth->requireUser();
        try {
            $this->app->auth->mustConfirm($u, App::post('current'));
            $this->app->auth->setPassword((int) $u['id'], App::post('password'));
        } catch (NoteException $e) {
            $this->account($e->getMessage());
            return;
        }
        $this->app->links->tellOfChange($u['email'], $u['username'], 'has a new password');
        App::flash('Password changed. Other devices have been logged out.');
        throw new Redirect('/account');
    }

    /** Switches the sidebar between the note tree and the list of types. */
    public function navigation(): void
    {
        $u = $this->app->auth->requireUser();
        $this->app->db->run('UPDATE {users} SET nav_mode = ? WHERE id = ?', [App::post('mode') === 'type' ? 'type' : 'tree', $u['id']]);
        throw App::back();
    }

    public function editor(): void
    {
        $u = $this->app->auth->requireUser();
        $this->app->db->run('UPDATE {users} SET visual_editor = ? WHERE id = ?', [(int) (App::post('visual') === '1'), $u['id']]);
        http_response_code(204);
    }

    public function inviteForm(string $token, string $error = ''): void
    {
        $this->app->render('invite', ['title' => 'Join a campaign', 'invite' => $this->invite($token), 'token' => $token, 'error' => $error, 'providers' => $this->app->providers->on()]);
    }

    public function acceptInvite(string $token): void
    {
        $invite = $this->invite($token);
        $db = $this->app->db;
        try {
            $db->transaction(function () use ($invite, $db): void {
                $user = $this->app->auth->user();
                if (!$user) {
                    $user = $this->app->auth->createUser(App::post('username'), App::post('password'));
                }
                // An invite never changes the role of someone who is already a member.
                $db->run('INSERT IGNORE INTO {members} (campaign_id, user_id, role) VALUES (?,?,?)', [$invite['campaign_id'], $user['id'], $invite['role']]);
                $this->app->offers->joined((int) $invite['campaign_id'], (int) $user['id']);
                if (!$this->app->auth->user()) {
                    $this->app->auth->login($user);
                }
            });
        } catch (NoteException $e) {
            $this->inviteForm($token, $e->getMessage());
            return;
        }
        throw new Redirect('/c/' . $invite['slug']);
    }
}
