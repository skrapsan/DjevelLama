<?php
declare(strict_types=1);

namespace DjevelLama;

/** Choices administrators make for the whole site, and secrets the site makes for itself. */
final class Settings
{
    private ?array $all = null;

    public function __construct(private Db $db)
    {
    }

    public function get(string $name): string
    {
        $this->all ??= array_column($this->db->all('SELECT name, value FROM {settings}'), 'value', 'name');
        return $this->all[$name] ?? '';
    }

    /** Looks everything up again the next time. */
    public function forget(): void
    {
        $this->all = null;
    }

    public function set(string $name, string $value): void
    {
        $this->db->run('REPLACE INTO {settings} (name, value) VALUES (?,?)', [$name, $value]);
        $this->all = null;
    }

    /** A random key that is made the first time it is needed. */
    public function secret(string $name): string
    {
        if ($this->get($name) === '') {
            $this->db->run('INSERT IGNORE INTO {settings} (name, value) VALUES (?,?)', [$name, bin2hex(random_bytes(32))]);
            $this->all = null;
        }
        return $this->get($name);
    }
}
