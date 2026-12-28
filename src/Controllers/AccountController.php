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
        $this->app->render('login', ['title' => 'Log in', 'error' => $error, 'mail' => $this->app->mail->isOn(), 'signUp' => $this->app->signUps->isOpen()]);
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
        $this->app->render('login', ['title' => 'Log in', 'error' => $error, 'mail' => $this->app->mail->isOn(), 'signUp' => $this->app->signUps->isOpen()]);
    }

    public function logout(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
        throw new Redirect('/login');
    }

    public function account(string $error = ''): void
    {
        $this->app->auth->requireUser();
        $this->app->render('account', ['title' => 'Your account', 'error' => $error, 'mail' => $this->app->mail->isOn()]);
    }

    public function changePassword(): void
    {
        $u = $this->app->auth->requireUser();
        if (!password_verify(App::post('current'), $u['password_hash'])) {
            $this->account('Your current password was not right.');
            return;
        }
        try {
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
        $this->app->render('invite', ['title' => 'Join a campaign', 'invite' => $this->invite($token), 'token' => $token, 'error' => $error]);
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

    private function invite(string $token): array
    {
        return $this->app->db->one('SELECT i.*, c.name, c.slug FROM {invites} i JOIN {campaigns} c ON c.id = i.campaign_id WHERE i.token_hash = ? AND i.expires_at > UTC_TIMESTAMP()', [hash('sha256', $token)])
            ?? throw new HttpError(404, 'This invite link has expired or been withdrawn. Ask your game master for a new one.');
    }
}
