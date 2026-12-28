<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\{App, Mailer};
use DjevelLama\Http\{HttpError, Redirect};
use DjevelLama\Notes\NoteException;

/** Email addresses, and new passwords for those who forgot theirs. */
final class EmailController extends Controller
{
    private const DEAD_LINK = 'This link has been used already, or is too old. Ask for a new one.';

    public function change(): void
    {
        $u = $this->app->auth->requireUser();
        $this->mustBeOn();
        if (!$this->app->auth->allows("password|{$u['id']}", 10)) {
            throw new HttpError(429, 'Too many attempts. Wait 15 minutes and try again.');
        }
        if (!password_verify(App::post('current'), $u['password_hash'])) {
            throw $this->toAccount('Your password was not right, so your email address was not changed.');
        }
        if (App::post('action') === 'remove') {
            if ($u['email'] !== null) {
                $this->app->links->remove($u);
            }
            throw $this->toAccount('Your email address has been removed.');
        }
        $email = Mailer::address(App::post('email'));
        if ($email === null) {
            throw $this->toAccount('That does not look like an email address.');
        }
        if ($email === $u['email']) {
            throw $this->toAccount('That is already your email address.');
        }
        if (!$this->app->auth->allows("confirm|{$u['id']}", 5) || !$this->app->auth->allows("mail|$email", 3)) {
            throw $this->toAccount('Several emails have been sent already. Look in your spam folder, or try again in 15 minutes.');
        }
        throw $this->toAccount($this->app->links->askToConfirm($u, $email)
            ? "An email is on its way to $email. Open the link in it to finish."
            : 'The email could not be sent. Ask the administrator of this site to check the email settings.');
    }

    public function confirmForm(string $token): void
    {
        $link = $this->app->links->find('confirm', $token) ?? throw new HttpError(404, self::DEAD_LINK);
        $this->app->render('email_confirm', ['title' => 'Confirm your email address', 'link' => $link]);
    }

    /** Programs that check emails for viruses open the links in them, so only the button confirms. */
    public function confirm(string $token): void
    {
        $link = $this->app->links->find('confirm', $token) ?? throw new HttpError(404, self::DEAD_LINK);
        try {
            $this->app->links->confirm($link);
        } catch (NoteException $e) {
            throw new HttpError(422, $e->getMessage());
        }
        App::flash("{$link['email']} now belongs to the account {$link['username']}.");
        throw new Redirect($this->app->auth->user() ? '/account' : '/login');
    }

    public function forgotForm(string $error = ''): void
    {
        $this->mustBeOn();
        $this->app->render('forgot', ['title' => 'Forgot your password?', 'error' => $error, 'captcha' => $this->app->captcha->isOn()]);
    }

    public function forgot(): void
    {
        $this->mustBeOn();
        $done = microtime(true) + 1.5;
        $email = Mailer::address(App::post('email'));
        $error = match (true) {
            $email === null => 'That does not look like an email address.',
            !$this->app->captcha->passes(App::post('altcha')) => 'Tick “I\'m not a robot” and try again.',
            default => '',
        };
        if ($error !== '') {
            http_response_code(422);
            $this->forgotForm($error);
            return;
        }
        if (!$this->app->auth->allows("forgot|{$_SERVER['REMOTE_ADDR']}", 10)) {
            throw new HttpError(429, 'Too many attempts. Wait 15 minutes and try again.');
        }
        if ($this->app->auth->allows("mail|$email", 3)) {
            $this->app->links->askToReset($email);
        }
        // The same answer after the same time, so nobody can find out who has an account.
        usleep(max(0, (int) (($done - microtime(true)) * 1e6)));
        App::flash("If an account uses $email, an email with a link is on its way. The link works for one hour. Look in your spam folder if you cannot find it.");
        throw new Redirect('/login');
    }

    public function resetForm(string $token, string $error = ''): void
    {
        $link = $this->app->links->find('reset', $token) ?? throw new HttpError(404, self::DEAD_LINK);
        $this->app->render('reset', ['title' => 'Choose a new password', 'link' => $link, 'token' => $token, 'error' => $error]);
    }

    public function reset(string $token): void
    {
        $link = $this->app->links->find('reset', $token) ?? throw new HttpError(404, self::DEAD_LINK);
        try {
            $this->app->links->reset($link, App::post('password'));
        } catch (NoteException $e) {
            http_response_code(422);
            $this->resetForm($token, $e->getMessage());
            return;
        }
        App::flash('Your password has been changed, and you have been logged out everywhere. Log in with the new one.');
        throw new Redirect('/login');
    }

    public function captcha(): void
    {
        header('Content-Type: application/json');
        echo json_encode($this->app->captcha->challenge(), JSON_THROW_ON_ERROR);
    }

    public function settings(): void
    {
        $this->app->auth->requireAdmin();
        $settings = $this->app->settings;
        if (App::post('action') === 'off') {
            $settings->set('mail_from', '');
            App::flash('Email is turned off.');
            throw new Redirect('/admin');
        }
        $from = Mailer::sender(App::post('from'));
        $to = Mailer::address(App::post('to'));
        if ($from === null || $to === null) {
            App::flash('Write one address to send from and one to send the test to.');
            throw new Redirect('/admin');
        }
        $url = (App::isHttps() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '') . App::$base;
        if (!preg_match('#^https?://[a-z0-9.-]+(:\d+)?(/[^\s<>"]*)?$#iD', $url)) {
            throw new HttpError(400, 'Open this page with the normal address of the site and try again.');
        }
        $before = $settings->get('mail_from');
        $settings->set('mail_from', $from);
        $settings->set('site_url', $url);
        if (!$this->app->mail->send($to, 'Test from DjevelLama', "Email from DjevelLama works.\n\n" . $this->app->mail->link('/') . "\n")) {
            $settings->set('mail_from', $before);
            App::flash("The server refused to send as $from, so nothing was changed. Some web hosts must be told which address a site may send from.");
            throw new Redirect('/admin');
        }
        App::flash("Email is on, and a test is on its way to $to. If it does not arrive, look in the spam folder, and then check with your web host that the site may send as $from.");
        throw new Redirect('/admin');
    }

    private function mustBeOn(): void
    {
        if (!$this->app->mail->isOn()) {
            throw App::notFound();
        }
    }

    private function toAccount(string $message): Redirect
    {
        App::flash($message);
        return new Redirect('/account');
    }
}
