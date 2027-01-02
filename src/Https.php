<?php
declare(strict_types=1);

namespace DjevelLama;

/**
 * Sends people on to the secure address. Not every site has one, and sending people to an address that does not work would lock
 * them out, so it is only done to those an administrator has used while logged in, or has chosen in config.php.
 */
final class Https
{
    private const MOST = 10;

    public function __construct(private Settings $settings, private string $chosen = '')
    {
    }

    /** Remembers that this address works. The first of two with and without www is the one that counts. */
    public function works(string $host): void
    {
        $known = $this->known();
        $host = strtolower($host);
        if (self::isHost($host) && !array_intersect([$host, self::sister($host)], $known)) {
            $this->settings->set('https_hosts', implode(' ', array_slice([...$known, $host], -self::MOST)));
        }
    }

    /** The host to use, or null if none is known to work. With and without www lead to the same one, since a login on one does not count on the other. */
    public function instead(string $host): ?string
    {
        $host = strtolower($host);
        $known = $this->known();
        return array_find($known, fn ($h) => $h === $host || $h === self::sister($host));
    }

    private static function sister(string $host): string
    {
        return str_starts_with($host, 'www.') ? substr($host, 4) : "www.$host";
    }

    /** @return list<string> the one that counts first */
    private function known(): array
    {
        if (self::isHost($this->chosen)) {
            return [strtolower($this->chosen)];
        }
        $known = array_filter(explode(' ', $this->settings->get('https_hosts')), self::isHost(...));
        // The address in emails is the one that an administrator had open when they turned them on.
        $mail = parse_url($this->settings->get('site_url')) ?: [];
        return array_values(array_unique([...($mail['scheme'] ?? '') === 'https' && !isset($mail['port']) ? [strtolower($mail['host'] ?? '')] : [], ...$known]));
    }

    private static function isHost(string $host): bool
    {
        return preg_match('/^[a-z0-9.-]{1,200}$/Di', $host) === 1;
    }
}
