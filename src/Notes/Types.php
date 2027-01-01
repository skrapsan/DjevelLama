<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

/** The kinds of wiki entry. Each has its own folder and a starting template. */
final class Types
{
    private const STATISTICS = ":::secret Game statistics\n\n| Attribute | Value |\n| --- | --- |\n|  |  |\n\n:::\n\n";

    public const ALL = [
        'knowledge' => ['Knowledge base', 'knowledge entry', 'Knowledge', "", 'world'],
        'location' => ['Locations', 'location', 'Locations', "{{What anyone would notice on arrival}}\n\n## Places of interest\n\n- {{A place worth a visit}}\n- {{A place people avoid}}\n\n## People\n\n- {{Who runs it}}\n- {{Who to ask for help}}\n\n## Nearby\n\n- {{Neighbouring areas}}\n\n:::secret What is really going on\n\n{{What visitors do not know}}\n\n## Adventure hooks\n\n1. {{What could draw the players here?}}\n2. {{What goes wrong if nobody acts?}}\n\n:::\n", 'world'],
        'map' => ['Maps', 'map', 'Maps', "", 'world'],
        'faction' => ['Factions', 'faction', 'Factions', "{{What the public knows}}\n\n## Goals\n\n- {{What they say they want}}\n\n## People\n\n- **Leader:** {{name}}\n- **First contact:** {{who the players meet first}}\n- **Famous member:** {{name}}\n\n## Places\n\n- {{Where they meet}}\n\n## Allies and enemies\n\n- **Allies:** {{names}}\n- **Enemies:** {{names}}\n\n:::secret Hidden agenda\n\n{{What they really want}}\n\n- **Opposition from within:** {{name}}\n- **Black sheep:** {{name}}\n\n## Adventure hooks\n\n1. {{How do they need the players?}}\n2. {{How do they stand in the way?}}\n\n:::\n", 'world'],
        'opponent' => ['Opponents and NPCs', 'opponent or NPC', 'Opponents', "{{Appearance and manner}}\n\n" . self::STATISTICS . ":::secret Motives and tactics\n\n- **Wants:** {{what}}\n- **Fears:** {{what}}\n- **In a fight:** {{how they act, and when they give up}}\n\n:::\n", 'world'],
        'encounter' => ['Encounters', 'encounter', 'Encounters', "## Setup\n\n{{Where, and what the players see first}}\n\n## Opponents\n\n- 3 x {{[[Name]]}}\n\n## Development\n\n{{What happens next, whoever wins}}\n\n## Rewards\n\n- {{Treasure or knowledge}}\n", 'world'],
        'item' => ['Items', 'item', 'Items', "{{What it looks like}}\n\n:::secret True properties\n\n{{What it does}}\n\n:::\n", 'world'],
        'ability' => ['Spells and abilities', 'spell or ability', 'Abilities', "{{What it does}}\n", 'world'],
        'calendar' => ['Calendars', 'calendar', 'Calendars', "", 'world'],
        'event' => ['Events', 'event', 'Events', "{{What happens}}\n\n## Involved\n\n- {{People and factions}}\n", 'world'],
        'session' => ['Sessions', 'session', 'Sessions', "## Recap\n\n{{What happened}}\n\n## Loot and rewards\n\n- {{What they found}}\n\n:::secret Prep and loose threads\n\n- {{What to have ready}}\n- {{What is still open}}\n\n:::\n", 'campaign'],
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

    /** @param bool $fields whether it has fields for a game system, which take the place of a table to fill in */
    public static function template(string $t, bool $fields = false): string
    {
        return $fields ? str_replace(self::STATISTICS, '', self::ALL[$t][3]) : self::ALL[$t][3];
    }

    public static function defaultScope(string $t): string
    {
        return self::ALL[$t][4];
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
