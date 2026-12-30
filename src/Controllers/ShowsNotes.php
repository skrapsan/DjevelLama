<?php
declare(strict_types=1);

namespace DjevelLama\Controllers;

use DjevelLama\App;
use DjevelLama\Notes\{Document, Hints, Secrets, Viewer, WikiLinks};

/** Turns the text of notes into HTML with only what the viewer may see. */
trait ShowsNotes
{
    /** @return array<string,string> HTML by name */
    private function properties(Document $doc, callable $resolver, callable $pictures): array
    {
        return array_map(fn ($v) => preg_replace('#^<p>(.*)</p>\s*$#s', '$1', $this->app->markdown->html($v, $resolver, $pictures)), $doc->shownProperties());
    }

    /** Players see links to hidden or missing notes as plain text, so the two look the same. */
    private function resolver(array $c, Viewer $v): callable
    {
        $names = $this->app->notes->names($c);
        return function (string $name) use ($c, $v, $names): ?array {
            $hit = $names[WikiLinks::key($name)] ?? null;
            // In the public wiki, a campaign's section leads to the main part for the world's notes.
            $base = App::$base . '/' . ($hit !== null && $hit['campaign_id'] === null ? $c['main_path'] ?? $c['path'] : $c['path']);
            if ($hit !== null && $v->canSee($hit['uid'])) {
                return ["$base/note/{$hit['uid']}", 'wikilink'];
            }
            return $v->seesAll ? ["$base/new?title=" . rawurlencode($name), 'wikilink missing'] : null;
        };
    }

    /** Text and its pictures are always revealed together, so visible text may show all of its pictures. */
    private function pictures(array $c, Viewer $v): callable
    {
        $images = $this->app->images->all($c);
        return function (string $name) use ($c, $v, $images): array|string|null {
            $i = $images[WikiLinks::key($name)] ?? null;
            if ($i === null) {
                return $v->seesAll ? "Missing picture: $name" : null;
            }
            return [App::$base . "/{$c['path']}/image/{$i['uid']}", (int) $i['width'], (int) $i['height']];
        };
    }

    /** @param ?array $reveals null leaves out the reveal controls */
    private function renderNodes(array $nodes, array $c, Viewer $v, string $uid, callable $resolver, callable $pictures, ?array $reveals): string
    {
        $html = '';
        foreach ($nodes as $node) {
            if (isset($node['text'])) {
                $html .= $this->app->markdown->html(Hints::strip($node['text']), $resolver, $pictures);
                continue;
            }
            if (!$v->canSee($uid, $node['path'])) {
                continue;
            }
            $to = $reveals[$node['key']] ?? [];
            $state = $v->seesAll && !$to ? 'hidden' : 'revealed';
            $html .= '<section class="secret is-' . $state . '"><header><h4>' . e(Hints::strip($node['title']) ?: 'Secret') . '</h4>';
            if ($v->seesAll && $reveals !== null) {
                $html .= $node['key'] === Secrets::UNKEYED ? '<span>Rebuild the index to be able to reveal this</span>'
                    : NoteController::revealControl($c, $uid, $node['key'], $to);
            }
            $html .= '</header>' . $this->renderNodes($node['children'], $c, $v, $uid, $resolver, $pictures, $reveals) . '</section>';
        }
        return $html;
    }
}
