<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\{App, Captcha, Mailer};
use DjevelLama\Http\{HttpError, Redirect};
use DjevelLama\Notes\NoteException;

/** Asking for an account without an invite, and the administrators' answers. */
final class SignUpController extends Controller
{
    public function form(string $error = ''): void
    {
        $this->mustBeOpen();
        if ($this->app->auth->user()) {
            throw new Redirect('/');
        }
        $this->app->render('sign_up', ['title' => 'Ask for an account', 'error' => $error, 'captcha' => $this->app->captcha->isOn(), 'providers' => $this->app->providers->on()]);
    }

    public function ask(): void
    {
        $this->mustBeOpen();
        $done = microtime(true) + 1.5;
        $email = Mailer::address(App::post('email'));
        try {
            if ($email === null) {
                throw new NoteException('That does not look like an email address.');
            }
            if (!$this->app->captcha->passes(App::post('altcha'))) {
                throw new NoteException(Captcha::FAILED);
            }
            if (!$this->app->auth->allows("sign up|{$_SERVER['REMOTE_ADDR']}", 10)) {
                throw new HttpError(429, 'Too many attempts. Wait 15 minutes and try again.');
            }
            $this->app->signUps->ask(App::post('username'), App::post('password'), $email, self::message());
        } catch (NoteException $e) {
            http_response_code(422);
            $this->form($e->getMessage());
            return;
        }
        // The same answer after the same time, so nobody can find out who has an account.
        self::waitUntil($done);
        App::flash("An email is on its way to $email. Open the link in it to finish. Look in your spam folder if you cannot find it.");
        throw new Redirect('/login');
    }

    public function confirmForm(string $token): void
    {
        $this->app->render('sign_up_confirm', ['title' => 'Confirm your email address', 'request' => $this->request($token)]);
    }

    /** Programs that check emails for viruses open the links in them, so only the button confirms. */
    public function confirm(string $token): void
    {
        try {
            $this->app->signUps->confirm($this->request($token));
        } catch (NoteException $e) {
            throw new HttpError(422, $e->getMessage() . ' If you need to, ask for an account again.');
        }
        App::flash('Your email address is confirmed. An administrator will look at your request, and you will get an email when it has been approved.');
        throw new Redirect('/login');
    }

    public function switch(): void
    {
        $this->app->auth->requireAdmin();
        $on = App::post('action') === 'on';
        if ($on && !$this->app->mail->isOn()) {
            App::flash('Turn on email first. People must confirm their address when they sign up.');
            throw new Redirect('/admin');
        }
        $this->app->settings->set('sign_up', $on ? 'on' : '');
        App::flash($on ? 'Anyone can now ask for an account from the login page.' : 'Sign-up is closed. Requests that are waiting can still be approved.');
        throw new Redirect('/admin');
    }

    public function decide(string $id): void
    {
        $this->app->auth->requireAdmin();
        $request = array_column($this->app->signUps->waiting(), null, 'id')[$id] ?? null;
        try {
            if ($request === null) {
                throw new NoteException('Someone else has already decided on this request.');
            }
            $approve = App::post('action') === 'approve';
            $told = $approve ? $this->app->signUps->approve($request) : $this->app->signUps->decline($request);
            App::flash(($approve ? 'Approved' : 'Declined') . " {$request['username']}. " . ($told ? 'They have been told by email.' : "No email could be sent, so tell them yourself at {$request['email']}."));
        } catch (NoteException $e) {
            App::flash($e->getMessage());
        }
        throw new Redirect('/admin');
    }

    private function request(string $token): array
    {
        $this->mustBeOpen();
        return $this->app->signUps->find($token) ?? throw new HttpError(404, 'This link has been used already, or is too old. If you have not confirmed your address yet, ask for an account again.');
    }

    private function mustBeOpen(): void
    {
        if (!$this->app->signUps->isOpen()) {
            throw new HttpError(404, 'This site does not take new requests for accounts. Ask your game master for an invite link.');
        }
    }
}
