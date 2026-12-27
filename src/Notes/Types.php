<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

/** The kinds of wiki entry. Each has its own folder and a starting template. */
final class Types
{
    public const ALL = [
        'knowledge' => ['Knowledge base', 'knowledge entry', 'Knowledge', "", 'world'],
        'location' => ['Locations', 'location', 'Locations', "What anyone would notice on arrival.\n\n## Places of interest\n\n## People\n\n:::secret What is really going on\n\n:::\n", 'world'],
        'map' => ['Maps', 'map', 'Maps', "", 'world'],
        'faction' => ['Factions', 'faction', 'Factions', "What the public knows.\n\n## Goals\n\n## Members\n\n:::secret Hidden agenda\n\n:::\n", 'world'],
        'opponent' => ['Opponents and NPCs', 'opponent or NPC', 'Opponents', "Appearance and manner.\n\n:::secret Game statistics\n\n| Attribute | Value |\n| --- | --- |\n|  |  |\n\n:::\n\n:::secret Motives and tactics\n\n:::\n", 'world'],
        'encounter' => ['Encounters', 'encounter', 'Encounters', "## Setup\n\n## Opponents\n\n- 3 x [[ ]]\n\n## Development\n\n## Rewards\n", 'world'],
        'item' => ['Items', 'item', 'Items', "Description.\n\n:::secret True properties\n\n:::\n", 'world'],
        'ability' => ['Spells and abilities', 'spell or ability', 'Abilities', "Effect.\n", 'world'],
        'calendar' => ['Calendars', 'calendar', 'Calendars', "", 'world'],
        'event' => ['Events', 'event', 'Events', "", 'world'],
        'session' => ['Sessions', 'session', 'Sessions', "## Recap\n\n## Loot and rewards\n\n:::secret Prep and loose threads\n\n:::\n", 'campaign'],
    ];

    public static function valid(string $t): bool
    {
        return isset(self::ALL[$t]);
    }

    public static function plural(string $t): string
    {
        return self::ALL[$t][0];
    }

    public static function singular(string $t): string
    {
        return self::ALL[$t][1];
    }

    public static function folder(string $t): string
    {
        return self::ALL[$t][2];
    }

    public static function template(string $t): string
    {
        return self::ALL[$t][3];
    }

    public static function defaultScope(string $t): string
    {
        return self::ALL[$t][4];
    }

    /** @return array<string,array{template:string,scope:string}> for switching type in the editor */
    public static function starters(): array
    {
        return array_map(fn ($t) => ['template' => $t[3], 'scope' => $t[4]], self::ALL);
    }

    public static function fromFolder(string $folder): string
    {
        foreach (self::ALL as $key => $t) {
            if (strcasecmp($t[2], $folder) === 0) {
                return $key;
            }
        }
        return 'knowledge';
    }
}
