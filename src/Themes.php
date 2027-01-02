<?php
declare(strict_types=1);

namespace DjevelLama;

/**
 * How the site looks. A theme is a style sheet in assets/themes that is read after app.css and gives other values to the names
 * at its top: colours, fonts and the background. Someone's own choice counts first, then the campaign, its world and the site.
 */
final class Themes
{
    public const PLAIN = 'djevellama';
    /** id => [name, what it is like] */
    public const ALL = [
        self::PLAIN => ['DjevelLama', 'Night violet and marigold'],
        'old-school-blue' => ['Old school blue', 'Blue ink on graph paper'],
        'old-manuscript' => ['Old manuscript', 'Parchment, brown ink and red headings'],
        'starship' => ['Starship', 'Cool grey with an orange signal'],
        'high-contrast' => ['High contrast', 'Larger text that is easy to tell from the background'],
    ];

    public static function valid(mixed $id): bool
    {
        return is_string($id) && isset(self::ALL[$id]);
    }

    /**
     * @param ?array $ctx the campaign or world of the page; without one, such as on "Page not found", nothing tells that it exists
     * @param ?callable $can whether a theme that is not ready-made exists and can be used here
     */
    public static function for(?array $ctx, ?array $user, string $site, ?callable $can = null): string
    {
        $c = $ctx['campaign'] ?? $ctx;
        foreach ([$user['theme'] ?? null, $c['theme'] ?? null, $c['world_theme'] ?? null, $site] as $id) {
            if (self::valid($id) || (is_string($id) && $can !== null && $can($id))) {
                return $id;
            }
        }
        return self::PLAIN;
    }

    /** The id of a theme made for the world, or null if it is a ready-made one. */
    public static function own(mixed $id): ?string
    {
        return is_string($id) && str_starts_with($id, 'own:') ? substr($id, 4) : null;
    }

    /** The id of a theme installed on the site from a package, or null if it is another kind. */
    public static function pack(mixed $id): ?string
    {
        return is_string($id) && str_starts_with($id, 'pack:') ? substr($id, 5) : null;
    }

    /** The address of the style sheet, or an empty string for the plain look. */
    public static function css(string $id): string
    {
        return $id === self::PLAIN || !self::valid($id) ? '' : asset("themes/$id.css");
    }
}
