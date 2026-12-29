<?php
declare(strict_types=1);

namespace DjevelLama;

use AltchaOrg\Altcha\{Altcha, CreateChallengeOptions, VerifySolutionOptions};
use AltchaOrg\Altcha\Algorithm\Pbkdf2;

/** The bot check on public forms. ALTCHA makes the visitor's browser do some work, and nothing leaves this site. */
final class Captcha
{
    public const FAILED = 'Tick “I\'m not a robot” and try again.';
    private const COST = 5000;

    public function __construct(private Settings $settings)
    {
    }

    /** Browsers can only do the work on a secure page. A site without HTTPS has the limits on attempts instead. */
    public function isOn(): bool
    {
        return !str_starts_with($this->settings->get('site_url'), 'http://') || (bool) preg_match('#^http://(localhost|127\.0\.0\.1)(:\d+)?(/|$)#', $this->settings->get('site_url'));
    }

    public function challenge(): array
    {
        $c = $this->altcha()->createChallenge(new CreateChallengeOptions(
            algorithm: new Pbkdf2(), cost: self::COST, counter: random_int(1000, 3000), expiresAt: time() + 1200,
        ))->toArray();
        // Remembered here, so each one can be used once. A few, because forms can be open in several tabs.
        $_SESSION['captcha'] = array_slice([...($_SESSION['captcha'] ?? []), $c['signature']], -5);
        return $c;
    }

    public function passes(string $payload): bool
    {
        if (!$this->isOn()) {
            return true;
        }
        try {
            $options = new VerifySolutionOptions(payload: $payload, algorithm: new Pbkdf2());
            $signature = $options->payload->challenge->signature;
            if (!in_array($signature, $_SESSION['captcha'] ?? [], true) || !$this->altcha()->verifySolution($options)->verified) {
                return false;
            }
        } catch (\Throwable) {
            return false; // not something the bot check made
        }
        $_SESSION['captcha'] = array_values(array_diff($_SESSION['captcha'], [$signature]));
        return true;
    }

    private function altcha(): Altcha
    {
        $secret = $this->settings->secret('captcha_secret');
        return new Altcha(hmacSignatureSecret: $secret, hmacKeySignatureSecret: hash_hmac('sha256', 'key', $secret));
    }
}
