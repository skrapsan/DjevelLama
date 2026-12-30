<?php
declare(strict_types=1);

namespace DjevelLama;

/** Plain text email through the web host's own mail server. Off until an administrator chooses a sender. */
final class Mailer
{
    public function __construct(private Settings $settings)
    {
    }

    public function isOn(): bool
    {
        return $this->settings->get('mail_from') !== '';
    }

    /** @return ?string the address in the form it is stored, or null if it is not one */
    public static function address(string $typed): ?string
    {
        $email = strtolower(trim($typed));
        return strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
    }

    /** The sender ends up in a command on some servers, so only simple addresses will do. */
    public static function sender(string $typed): ?string
    {
        $email = self::address($typed);
        return $email !== null && preg_match('/^[a-z0-9][a-z0-9._+-]*@[a-z0-9.-]+$/D', $email) ? $email : null;
    }

    /**
     * Links use the address the administrator saved, never the one in the request,
     * which a stranger could fake to have the link lead somewhere else.
     */
    public function link(string $path): string
    {
        return $this->settings->get('site_url') . $path;
    }

    /** @return bool whether the server accepted the email, which does not prove that it arrives */
    public function send(string $to, string $subject, string $text): bool
    {
        $from = $this->settings->get('mail_from');
        if ($from === '') {
            return false;
        }
        $email = [$to, mb_encode_mimeheader($subject, 'UTF-8'), chunk_split(base64_encode($text)), [
            'From' => "DjevelLama <$from>",
            'Message-ID' => '<' . bin2hex(random_bytes(12)) . strrchr($from, '@') . '>',
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Transfer-Encoding' => 'base64',
            'Auto-Submitted' => 'auto-generated',
        ]];
        try {
            $sent = @mail(...$email, additional_params: "-f$from");
        } catch (\TypeError) {
            // Some web hosts, Uniweb among them, replace the last argument with null, and PHP then refuses to send.
            $sent = @mail(...$email);
        }
        if (!$sent) {
            error_log('An email could not be sent: ' . (error_get_last()['message'] ?? 'no reason given'));
        }
        return $sent;
    }
}
