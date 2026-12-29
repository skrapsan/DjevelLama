<?php
declare(strict_types=1);

namespace DjevelLama;

use DjevelLama\Notes\NoteException;

/** Asks Google or Discord who someone is, with OAuth 2. Each is off until an administrator adds its keys. */
final class Providers
{
    public const NAMES = ['google' => 'Google', 'discord' => 'Discord'];
    private const ADDRESSES = [
        'google' => ['https://accounts.google.com/o/oauth2/v2/auth', 'https://oauth2.googleapis.com/token', 'https://openidconnect.googleapis.com/v1/userinfo', 'openid email profile'],
        'discord' => ['https://discord.com/oauth2/authorize', 'https://discord.com/api/oauth2/token', 'https://discord.com/api/users/@me', 'identify email'],
    ];

    public function __construct(private Settings $settings)
    {
    }

    /** @return array<string,string> names of those that are turned on */
    public function on(): array
    {
        return array_filter(self::NAMES, fn ($id) => self::possible() && $this->settings->get("{$id}_id") !== '', ARRAY_FILTER_USE_KEY);
    }

    public static function possible(): bool
    {
        return extension_loaded('curl');
    }

    /** @return list<string> sites that forms may send people on to */
    public function origins(): array
    {
        return array_map(fn ($id) => preg_replace('#^(https?://[^/]+).*#', '$1', $this->addresses($id)[0]), array_keys($this->on()));
    }

    public function callback(string $id): string
    {
        return $this->settings->get('site_url') . "/login/$id/back";
    }

    /**
     * @param array $purpose given back by finish()
     * @return string the address to send the visitor to
     */
    public function start(string $id, array $purpose = []): string
    {
        // Both stay in the visitor's session, so an answer meant for someone else is of no use.
        $state = bin2hex(random_bytes(24));
        $verifier = bin2hex(random_bytes(32));
        $_SESSION['provider'] = ['id' => $id, 'state' => $state, 'verifier' => $verifier, 'purpose' => $purpose];
        [$authorize, , , $scope] = $this->addresses($id);
        return $authorize . '?' . http_build_query([
            'client_id' => $this->settings->get("{$id}_id"), 'redirect_uri' => $this->callback($id), 'response_type' => 'code', 'scope' => $scope, 'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256',
        ] + ($id === 'google' ? ['prompt' => 'select_account'] : []));
    }

    /** @return array{0:array{provider:string,subject:string,email:?string,name:string,label:string},1:array} who it is, and the purpose given to start() */
    public function finish(string $id, string $state, string $code): array
    {
        $name = self::NAMES[$id];
        $begun = $_SESSION['provider'] ?? null;
        unset($_SESSION['provider']);
        if ($begun === null || $begun['id'] !== $id || !hash_equals($begun['state'], $state)) {
            throw new NoteException("The login with $name was started in another window, or a long time ago. Try again.");
        }
        if ($code === '') {
            throw new NoteException("You did not finish the login with $name.");
        }
        [, $tokenUrl, $personUrl] = $this->addresses($id);
        $token = $this->request($tokenUrl, [CURLOPT_POSTFIELDS => http_build_query([
            'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $this->callback($id), 'code_verifier' => $begun['verifier'],
            'client_id' => $this->settings->get("{$id}_id"), 'client_secret' => $this->settings->get("{$id}_secret"),
        ])])['access_token'] ?? null;
        $person = is_string($token) ? $this->request($personUrl, [CURLOPT_HTTPHEADER => ["Authorization: Bearer $token", 'Accept: application/json']]) : [];
        $subject = $person[$id === 'google' ? 'sub' : 'id'] ?? '';
        if (!is_string($subject) || !preg_match('/^[\x21-\x7e]{1,255}$/D', $subject)) {
            throw new NoteException("$name did not confirm who you are. Try again, and tell the administrator of this site if it keeps happening.");
        }
        $text = fn (string $key) => is_string($person[$key] ?? null) ? trim($person[$key]) : '';
        $email = ($person[$id === 'google' ? 'email_verified' : 'verified'] ?? null) === true ? Mailer::address($text('email')) : null;
        $shown = $id === 'google' ? $text('name') : ($text('global_name') ?: $text('username'));
        return [['provider' => $id, 'subject' => $subject, 'email' => $email, 'name' => $shown,
            'label' => mb_substr($id === 'google' ? ($text('email') ?: $shown) : ($text('username') ?: $shown), 0, 254)], $begun['purpose']];
    }

    /** @return array the answer, or an empty one if anything went wrong */
    private function request(string $url, array $options): array
    {
        $curl = curl_init($url);
        curl_setopt_array($curl, $options + [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 10, CURLOPT_USERAGENT => 'DjevelLama']);
        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $answer = is_string($body) ? json_decode($body, true) : null;
        if ($status !== 200 || !is_array($answer)) {
            $why = is_string($answer['error'] ?? null) ? $answer['error'] : curl_error($curl);
            error_log("No useful answer from $url: status $status " . substr($why, 0, 200));
            return [];
        }
        return $answer;
    }

    /** The tests put a server of their own in place of both providers. */
    private function addresses(string $id): array
    {
        $test = (string) getenv('DJEVELLAMA_TEST_PROVIDER');
        return $test === '' ? self::ADDRESSES[$id] : ["$test/$id/authorize", "$test/$id/token", "$test/$id/me", self::ADDRESSES[$id][3]];
    }
}
