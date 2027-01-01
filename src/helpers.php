<?php
declare(strict_types=1);

function e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** A time in UTC from the database, for people. The browser shows it in their own time zone. */
function when(string $utc): string
{
    $t = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
    return '<time datetime="' . $t->format('Y-m-d\TH:i:s\Z') . '">' . $t->format('j M Y, H:i') . ' UTC</time>';
}

/** The icon for a type of note. Pass $named when nothing beside it says what the type is. */
function icon(string $type, bool $named = false): string
{
    $label = $named ? 'role="img" aria-label="' . e(ucfirst(DjevelLama\Notes\Types::singular($type))) . '"' : 'aria-hidden="true"';
    return '<svg class="icon" ' . $label . '><use href="' . asset('icons.svg') . '#' . e($type) . '"/></svg>';
}

/** Someone's picture, or their first letter. Their name must be beside it. $user needs username, picture, and id, or user_id when the row is about something they wrote. */
function face(array $user, string $size = ''): string
{
    if ($user['picture'] !== null) {
        return '<img class="face ' . $size . '" src="' . url("/picture/{$user['picture']}") . '" alt="" loading="lazy">';
    }
    return '<span class="face face-' . ($user['user_id'] ?? $user['id']) % 6 . " $size\" aria-hidden=\"true\">" . e(mb_strtoupper(mb_substr($user['username'], 0, 1))) . '</span>';
}

/** The picture of a campaign or a world, or its first letter. The name must be beside it. $x needs id, name and picture. */
function cover(array $x): string
{
    return $x['picture'] !== null ? '<img class="cover" src="' . url("/logo/{$x['picture']}") . '" alt="" loading="lazy">'
        : '<span class="cover face-' . $x['id'] % 6 . '" aria-hidden="true">' . e(mb_strtoupper(mb_substr($x['name'], 0, 1))) . '</span>';
}

/** How much there is to read in a public world. */
function pages(int $n): string
{
    return match ($n) { 0 => 'Nothing to read yet', 1 => 'One page', default => "$n pages" };
}

/** An index card for a campaign or a world, as an item in a list. $x needs id, name and picture. */
function card(array $x, string $path, string $line, string $text = ''): string
{
    return '<li class="card">' . cover($x) . '<div><h3><a href="' . url($path) . '">' . e($x['name']) . '</a></h3><p class="quiet">' . e($line) . '</p>' . ($text === '' ? '' : '<p>' . e($text) . '</p>') . '</div></li>';
}

/** Absolute path to a page or asset, wherever the app is installed. */
function url(string $path): string
{
    return e(DjevelLama\App::$base . $path);
}

/** A file in assets/. The address changes with the file, so no cache serves an old copy after an upgrade. */
function asset(string $file): string
{
    static $versions = [];
    $versions[$file] ??= substr(hash_file('xxh3', dirname(__DIR__) . "/assets/$file"), 0, 8);
    return url("/assets/$file") . '?v=' . $versions[$file];
}

function csrf(): string
{
    return '<input type="hidden" name="_csrf" value="' . e($_SESSION['csrf']) . '">';
}

/** The address of a note, seen from a campaign, a world or a part of the public wiki. World notes are always in the main part of a wiki, and those in another place than $c say so in `at`. */
function note_path(array $c, array $note): string
{
    return '/' . ($note['at'] ?? ($note['campaign_id'] === null ? $c['main_path'] ?? $c['path'] : $c['path'])) . "/note/{$note['uid']}";
}
