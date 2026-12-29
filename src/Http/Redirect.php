<?php
declare(strict_types=1);

namespace DjevelLama\Http;

/** Thrown to end a request with a redirect to a path inside the app, or to another site. */
final class Redirect extends \RuntimeException
{
    public function __construct(public readonly string $path, public readonly bool $external = false)
    {
        parent::__construct();
    }
}
