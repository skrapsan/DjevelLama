<?php
declare(strict_types=1);

namespace DjevelLama;

/**
 * Sends people on to the secure address. Not every site has one, and sending people to an address that does not work would lock
 * them out, so it is only done to those an administrator has used while logged in.
 */
final class Https
{
    private const MOST = 10;

    public function __construct(private Settings $settings)
    {
    }

    /** Remembers that this address works. */
    public function works(string $host): void
    {
        $known = $this->known();
        if (self::isHost($host) && !in_array(strtolower($host), $known, true)) {
            $this->settings->set('https_hosts', implode(' ', array_slice([strtolower($host), ...$known], 0, self::MOST)));
        }
    }

    /** The host to go to instead, or null. With or without www leads to the one that works, if only one is known. */
    public function instead(string $host): ?string
    {
        $host = strtolower($host);
        $known = $this->known();
        return array_find([$host, str_starts_with($host, 'www.') ? substr($host, 4) : "www.$host"], fn ($h) => in_array($h, $known, true));
    }

    /** @return list<string> */
    private function known(): array
    {
        $known = array_filter(explode(' ', $this->settings->get('https_hosts')), self::isHost(...));
        // The address in emails is the one that an administrator had open when they turned them on.
        $mail = parse_url($this->settings->get('site_url')) ?: [];
        return array_values(array_unique([...$known, ...($mail['scheme'] ?? '') === 'https' && !isset($mail['port']) ? [strtolower($mail['host'] ?? '')] : []]));
    }

    private static function isHost(string $host): bool
    {
        return preg_match('/^[a-z0-9.-]{1,200}$/Di', $host) === 1;
    }
}
