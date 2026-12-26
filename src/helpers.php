<?php
declare(strict_types=1);

function e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Absolute path to a page or asset, wherever the app is installed. */
function url(string $path): string
{
    return e(DjevelLama\App::$base . $path);
}

function csrf(): string
{
    return '<input type="hidden" name="_csrf" value="' . e($_SESSION['csrf']) . '">';
}
