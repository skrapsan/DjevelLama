<?php
declare(strict_types=1);

namespace DjevelLama\Http;

/** Thrown to end a request with a redirect to a path inside the app. */
final class Redirect extends \RuntimeException
{
    public function __construct(public readonly string $path)
    {
        parent::__construct();
    }
}
