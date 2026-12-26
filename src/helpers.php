<?php
declare(strict_types=1);

function e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** The icon for a type of note. Pass $named when nothing beside it says what the type is. */
function icon(string $type, bool $named = false): string
{
    $label = $named ? 'role="img" aria-label="' . e(ucfirst(DjevelLama\Notes\Types::singular($type))) . '"' : 'aria-hidden="true"';
    return '<svg class="icon" ' . $label . '><use href="' . url('/assets/icons.svg') . '#' . e($type) . '"/></svg>';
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
