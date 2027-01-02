<?php
declare(strict_types=1);

namespace DjevelLama\Notes;

/**
 * Tags suggested for each type of note, so people write the same thing the same way and can filter by it. Any other tag works too.
 * Players see the tags of a note, so none of these should give away a secret.
 */
final class StandardTags
{
    private const ALL = [
        'knowledge' => ['history', 'religion', 'magic', 'culture', 'law', 'language', 'legend', 'rumour', 'house rule'],
        'location' => ['region', 'city', 'town', 'village', 'district', 'building', 'inn', 'shop', 'temple', 'castle', 'dungeon', 'ruin', 'wilderness', 'road'],
        'map' => ['world', 'region', 'city', 'building', 'dungeon', 'battle map'],
        'faction' => ['guild', 'noble house', 'government', 'military', 'religious', 'criminal', 'company', 'adventurers'],
        'opponent' => ['npc', 'monster', 'humanoid', 'beast', 'undead', 'noble', 'merchant', 'guard', 'priest', 'scholar', 'criminal', 'ally', 'solo', 'elite', 'standard', 'minion'],
        'encounter' => ['combat', 'social', 'exploration', 'puzzle', 'trap', 'chase', 'stealth', 'travel', 'random'],
        'item' => ['weapon', 'armour', 'clothing', 'jewellery', 'potion', 'scroll', 'book', 'tool', 'treasure', 'vehicle', 'magic', 'consumable'],
        'ability' => ['spell', 'ritual', 'feat', 'attack', 'healing', 'protection', 'movement', 'illusion', 'summoning', 'passive'],
        'event' => ['battle', 'politics', 'festival', 'birth', 'death', 'founding', 'disaster', 'discovery', 'journey'],
        'session' => ['combat', 'social', 'exploration', 'travel', 'downtime', 'one-shot'],
    ];

    /** @return list<string> */
    public static function for(string $type): array
    {
        return self::ALL[$type] ?? [];
    }
}
