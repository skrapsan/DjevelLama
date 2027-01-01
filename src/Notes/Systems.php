<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

/**
 * The ready-made sets of fields: names only, never text from the rules.
 *
 * A group is [is it open, its fields]. An open group is seen by everyone who can see the note. The others
 * stay hidden until they are revealed. Renaming a group or a field here hides what people have written in it.
 */
final class Systems
{
    private const SIX = ['Strength', 'Dexterity', 'Constitution', 'Intelligence', 'Wisdom', 'Charisma'];

    /** id => [name, [type => [group => [open, fields]]]] */
    private const ALL = [
        'general' => ['General', [
            'opponent' => [
                'Statistics' => [false, ['Level', 'Health', 'Defence', 'Attack', 'Damage', 'Movement']],
                'Traits' => [false, ['Strengths', 'Weaknesses', 'Special']],
            ],
            'item' => [
                'Details' => [true, ['Kind', 'Price', 'Weight', 'Rarity', 'Damage', 'Protection']],
                'Hidden properties' => [false, ['Bonus', 'Charges', 'Drawback']],
            ],
            'ability' => ['Details' => [true, ['Level', 'Kind', 'Cost', 'Range', 'Duration', 'Damage']]],
        ]],
        'dnd5e' => ['D&D 5e', [
            'opponent' => [
                'Basics' => [false, ['Challenge Rating', 'XP', 'Size', 'Creature Type', 'Alignment', 'Proficiency Bonus']],
                'Combat' => [false, ['Armor Class', 'Initiative', 'Hit Points', 'Speed', 'Vulnerabilities', 'Resistances', 'Immunities']],
                'Abilities' => [false, [...self::SIX, 'Saving Throws', 'Skills', 'Gear', 'Senses', 'Languages']],
            ],
            'item' => [
                'Details' => [true, ['Item Type', 'Cost', 'Weight', 'Damage', 'Properties', 'Mastery', 'Armor Class']],
                'Magic' => [false, ['Rarity', 'Attunement', 'Bonus', 'Charges']],
            ],
            'ability' => ['Spell' => [true, ['Level', 'School', 'Classes', 'Casting Time', 'Range', 'Components', 'Duration', 'Saving Throw', 'Damage']]],
        ]],
        'pf1' => ['Pathfinder 1', [
            'opponent' => [
                'Basics' => [false, ['CR', 'XP', 'Alignment', 'Size', 'Creature Type', 'Init', 'Senses', 'Aura', 'Languages']],
                'Defense' => [false, ['AC', 'Touch AC', 'Flat-Footed AC', 'HP', 'Fort', 'Ref', 'Will', 'Defensive Abilities', 'DR', 'Immune', 'Resist', 'SR', 'Weaknesses']],
                'Offense' => [false, ['Speed', 'Melee', 'Ranged', 'Space', 'Reach', 'Special Attacks']],
                'Statistics' => [false, [...self::SIX, 'Base Atk', 'CMB', 'CMD', 'Feats', 'Skills', 'Gear']],
            ],
            'item' => [
                'Details' => [true, ['Item Type', 'Price', 'Weight', 'Slot', 'Damage', 'Critical', 'Range', 'Armor Bonus']],
                'Magic' => [false, ['Aura', 'CL', 'Bonus', 'Charges', 'Construction Cost']],
            ],
            'ability' => ['Spell' => [true, ['Level', 'School', 'Casting Time', 'Components', 'Range', 'Target', 'Area', 'Duration', 'Saving Throw', 'Spell Resistance']]],
        ]],
        'pf2' => ['Pathfinder 2', [
            'opponent' => [
                'Basics' => [false, ['Level', 'Rarity', 'Size', 'Traits', 'Perception', 'Senses', 'Languages', 'Skills']],
                'Attributes' => [false, self::SIX],
                'Defenses' => [false, ['AC', 'Fort', 'Ref', 'Will', 'HP', 'Hardness', 'Immunities', 'Weaknesses', 'Resistances']],
                'Offense' => [false, ['Speed', 'Melee', 'Ranged', 'Spell DC', 'Spell Attack']],
            ],
            'item' => [
                'Details' => [true, ['Item Type', 'Price', 'Bulk', 'Hands', 'Damage', 'Traits', 'AC Bonus']],
                'Magic' => [false, ['Level', 'Rarity', 'Usage', 'Activate', 'Frequency']],
            ],
            'ability' => ['Spell' => [true, ['Rank', 'Rarity', 'Traits', 'Traditions', 'Cast', 'Range', 'Area', 'Targets', 'Defense', 'Duration']]],
        ]],
        'drawsteel' => ['Draw Steel', [
            'opponent' => [
                'Basics' => [false, ['Level', 'Organization', 'Role', 'Keywords', 'EV']],
                'Combat' => [false, ['Stamina', 'Speed', 'Movement', 'Size', 'Stability', 'Free Strike', 'Immunity', 'Weakness', 'With Captain']],
                'Characteristics' => [false, ['Might', 'Agility', 'Reason', 'Intuition', 'Presence']],
            ],
            'item' => [
                'Details' => [true, ['Treasure Type', 'Echelon', 'Keywords']],
                'Crafting' => [false, ['Item Prerequisite', 'Project Source', 'Project Roll Characteristic', 'Project Goal']],
            ],
            'ability' => ['Ability' => [true, ['Level', 'Cost', 'Keywords', 'Action', 'Distance', 'Target', 'Power Roll', 'Tier 1', 'Tier 2', 'Tier 3', 'Trigger']]],
        ]],
        'shadowdark' => ['Shadowdark', [
            'opponent' => [
                'Combat' => [false, ['LV', 'AC', 'HP', 'ATK', 'MV', 'AL']],
                'Stats' => [false, self::SIX],
            ],
            'item' => [
                'Details' => [true, ['Cost', 'Gear Slots', 'Weapon Type', 'Range', 'Damage', 'AC', 'Properties']],
                'Magic' => [false, ['Bonus', 'Benefit', 'Curse', 'Personality']],
            ],
            'ability' => ['Spell' => [true, ['Tier', 'Class', 'Duration', 'Range']]],
        ]],
        'cypher' => ['Cypher System and Numenera', [
            'opponent' => [
                'Statistics' => [false, ['Level', 'Health', 'Damage Inflicted', 'Armor', 'Movement', 'Modifications']],
                'At the table' => [false, ['Motive', 'Environment', 'Combat', 'Interaction', 'Use', 'Loot', 'GM Intrusion']],
            ],
            'item' => [
                'Details' => [true, ['Kind', 'Form', 'Price']],
                'Workings' => [false, ['Level', 'Effect', 'Depletion']],
            ],
            'ability' => ['Ability' => [true, ['Tier', 'Cost', 'Kind', 'Range', 'Duration']]],
        ]],
    ];

    /** Fields of opponents that make sense to add up in an encounter. */
    private const TOTALS = ['general' => ['Health'], 'dnd5e' => ['XP', 'Hit Points'], 'pf1' => ['XP', 'HP'], 'pf2' => ['HP'], 'drawsteel' => ['EV', 'Stamina'], 'shadowdark' => ['HP'], 'cypher' => ['Health']];

    /** @return array<string,array{name:string,totals:list<string>,types:array<string,list<array{name:string,open:bool,fields:list<string>}>>}> */
    public static function all(): array
    {
        static $all = null;
        return $all ??= array_combine(array_keys(self::ALL), array_map(fn ($s, $id) => ['name' => $s[0], 'totals' => self::TOTALS[$id], 'types' => array_map(
            fn ($groups) => array_map(fn ($name, $g) => ['name' => $name, 'open' => $g[0], 'fields' => $g[1]], array_keys($groups), $groups), $s[1])], self::ALL, array_keys(self::ALL)));
    }
}
