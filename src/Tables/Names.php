<?php
declare(strict_types=1);

namespace DjevelLama\Tables;

/** The ready-made ancestries of each game system, and names for them. Only the names of the ancestries are from the games. */
final class Names
{
    /** Names for women, for men, and for the family. */
    private const POOLS = [
        'human' => ['Alda, Brenna, Clarice, Edda, Hilde, Isolde, Joan, Katrin, Mabel, Petra, Rowena, Sabine, Thea, Wilma, Yrsa', 'Aldric, Bram, Conrad, Edmund, Gareth, Hugo, Jorin, Lothar, Matthias, Osric, Rolf, Simon, Tobias, Ulf, Walter', 'Ashdown, Barrow, Carver, Drayton, Fenwick, Hale, Holt, Marsh, Pike, Redfern, Saltmarsh, Thatcher, Vance, Weaver, Yarrow'],
        'elf' => ['Aelira, Caelynn, Elowen, Faelith, Ilyana, Lirael, Maelis, Nimue, Saelihn, Sylvara, Thessaly, Vaelora, Ysera', 'Aerendil, Caelum, Corian, Elandor, Faelar, Ithilion, Laurent, Lysander, Naeris, Sorrel, Thalion, Vaeril, Ylirion', 'Brightwater, Dawnsong, Evenfall, Fernshade, Goldleaf, Moonbrook, Nightbloom, Silverbough, Starwhisper, Windmere'],
        'dwarf' => ['Brunna, Dagny, Disa, Gerda, Gudra, Helja, Inga, Marnet, Ragna, Signy, Thyra, Torvi, Ulla', 'Balgrim, Borin, Dagnar, Durgan, Gorm, Grimnir, Harbek, Kelgar, Orsik, Rurik, Stigan, Torbin, Ulfgar', 'Anvilbrand, Blackhammer, Coppervein, Deepdelver, Flintbeard, Goldforge, Graniteheart, Ironbrow, Oreseeker, Stonehelm'],
        'halfling' => ['Amaranth, Bluebell, Clover, Daisy, Elsie, Hazel, Lily, Marigold, Nettie, Poppy, Rosie, Tansy, Willa', 'Alfie, Barnaby, Corky, Dillon, Finch, Hob, Jasper, Milo, Ned, Otto, Perrin, Tuck, Wendel', 'Applebarrel, Barleymow, Butterfield, Cheesewright, Goodkettle, Greenhill, Honeypot, Merryweather, Plumtree, Quickstep'],
        'gnome' => ['Bimpsy, Dilly, Ellywick, Fizzina, Gilda, Lini, Nissa, Orla, Pippa, Tana, Trixi, Wizzy, Zanna', 'Alvin, Boddle, Dimble, Erky, Fonkin, Gimble, Jebbo, Nackle, Pock, Quillan, Sprocket, Tink, Wrenn', 'Bafflestone, Clockspring, Cogsworth, Dazzlewick, Fiddlefen, Glimmergear, Nimblenook, Pebblepocket, Sparkbottle, Tumblebrass'],
        'orc' => ['Arga, Baggi, Ekka, Grasha, Huzra, Kansif, Mogra, Ovak, Sharn, Shura, Ugra, Vola, Yazga', 'Brakk, Dench, Garruk, Grosh, Holg, Krusk, Mhurren, Ogham, Rendar, Shump, Thokk, Urzul, Varg', 'Ashtusk, Bonebreaker, Direfang, Ironjaw, Redspear, Skullsplitter, Stormhowl, Thornhide, Wolfkin'],
        'goblin' => ['Blix, Chikka, Fenza, Gretch, Krizz, Mizzi, Nik-Nik, Pogga, Rissa, Snee, Yikka, Zibby', 'Bogrot, Dreg, Fizzlenose, Grib, Kleek, Mugwort, Nozz, Pog, Ratsnik, Skab, Twig, Zorp', 'Bentear, Candlethief, Fireeater, Kettlehead, Mudfoot, Pickletooth, Ratcatcher, Rustnail, Sootfinger'],
        'dragon' => ['Akra, Biri, Daarixa, Farideh, Harann, Jheri, Kava, Mishann, Nala, Raiann, Sora, Thava, Uadjit', 'Arjhan, Balasar, Bharash, Donaar, Ghesh, Heskan, Kriv, Medrash, Nadarr, Pandjed, Rhogar, Shedinn, Torinn', 'Ashenscale, Bronzewing, Cinderclaw, Emberthroat, Flamecrest, Goldenscale, Irontail, Stormbreath, Sunscale'],
        'infernal' => ['Ashara, Belith, Damaia, Ezra, Inara, Kallista, Lerissa, Makaria, Nemeia, Orianna, Rieta, Vesper, Zaira', 'Akmenos, Azarel, Cassius, Damakos, Ekemon, Iados, Leucis, Mordai, Pelaios, Skamos, Therai, Valen, Zephon', 'Blackthorn, Cinder, Duskborn, Emberlain, Graves, Hollow, Nightshade, Ravenscar, Sorrow, Vex'],
        'celestial' => ['Aurelia, Celestine, Dawn, Elysia, Gloria, Lumina, Mirabel, Seraphine, Solana, Verity, Zadkia', 'Ariel, Azrael, Castiel, Evander, Lucan, Micah, Nathaniel, Raziel, Solomon, Tobiel, Uriah', 'Brightwing, Daystar, Goldenvoice, Highmoor, Lightbearer, Morrow, Skyward, Truehart'],
        'giant' => ['Arunna, Gaulea, Ilikan, Keothi, Maveith, Nalla, Orilo, Paavu, Thalai, Uthala, Vaunea', 'Auglath, Eglath, Gauthak, Ilikar, Kavaki, Lo-Karn, Manneo, Nalok, Thotham, Vaunek, Vimak', 'Bearkiller, Dawncaller, Flintfinder, Highclimber, Keeneye, Lonehunter, Longleaper, Stormwalker, Twice-Orphaned'],
        'nature' => ['Acorn, Briar, Dewdrop, Fern, Heather, Ivy, Juniper, Maple, Primrose, Willow', 'Alder, Birch, Bramble, Cedar, Hawthorn, Lichen, Moss, Oakley, Reed, Thistle', 'of the Deep Roots, of the Green Hollow, of the Mushroom Ring, of the Old Oak, of the Quiet Glade, of the Spring Rain'],
        'feline' => ['Ashani, Jalissa, Kesh, Leyla, Mirri, Nasha, Saphra, Tishka, Zafira', 'Azhar, Darro, Jirran, Kiran, Marrash, Rajah, Shiro, Taban, Zarrek', 'Amberclaw, Longwhisker, Nightpaw, Silkstep, Sunstripe, Swifttail, Velvetfoot'],
        'order' => ['Axia, Dyada, Helica, Lemma, Matrisa, Octave, Prisma, Quarta, Tessera, Vecta', 'Axiom, Cubis, Dekar, Gnomon, Isocel, Octan, Radian, Sextus, Theorem, Vertex', 'of the Even Plane, of the Fifth Angle, of the First Proof, of the Hollow Sphere, of the Last Ratio'],
        'time' => ['Aeona, Chronis, Epocha, Hora, Kairi, Minuet, Perpetua, Sekunda, Vesna', 'Aeon, Chronor, Epoch, Horatio, Kairos, Solstin, Tempus, Tock, Yesterin', 'of the Broken Hour, of the First Dawn, of the Lost Year, of the Second Tomorrow'],
    ];

    /** Ancestry => [how common, where its names are from] */
    private const CLASSIC = ['Human' => [5, 'human'], 'Elf' => [2, 'elf'], 'Dwarf' => [2, 'dwarf'], 'Halfling' => [2, 'halfling'], 'Gnome' => [1, 'gnome'], 'Orc' => [1, 'orc'],
        'Half-elf' => [1, 'human elf'], 'Half-orc' => [1, 'human orc'], 'Dragonborn' => [1, 'dragon'], 'Tiefling' => [1, 'infernal']];
    private const SETS = [
        'dnd5e' => ['Human' => [5, 'human'], 'Elf' => [2, 'elf'], 'Dwarf' => [2, 'dwarf'], 'Halfling' => [2, 'halfling'], 'Gnome' => [1, 'gnome'], 'Orc' => [1, 'orc'], 'Dragonborn' => [1, 'dragon'],
            'Tiefling' => [1, 'infernal'], 'Aasimar' => [1, 'celestial'], 'Goliath' => [1, 'giant']],
        'pf1' => ['Human' => [5, 'human'], 'Elf' => [2, 'elf'], 'Dwarf' => [2, 'dwarf'], 'Halfling' => [2, 'halfling'], 'Gnome' => [1, 'gnome'], 'Half-elf' => [1, 'human elf'], 'Half-orc' => [1, 'human orc']],
        'pf2' => ['Human' => [5, 'human'], 'Elf' => [2, 'elf'], 'Dwarf' => [2, 'dwarf'], 'Halfling' => [2, 'halfling'], 'Gnome' => [1, 'gnome'], 'Goblin' => [2, 'goblin'], 'Orc' => [1, 'orc'],
            'Leshy' => [1, 'nature'], 'Catfolk' => [1, 'feline']],
        'drawsteel' => ['Human' => [5, 'human'], 'Devil' => [1, 'infernal'], 'Dragon knight' => [1, 'dragon'], 'Dwarf' => [2, 'dwarf'], 'Hakaan' => [1, 'giant'], 'High elf' => [1, 'elf'], 'Wode elf' => [1, 'elf'],
            'Memonek' => [1, 'order'], 'Orc' => [1, 'orc'], 'Polder' => [2, 'halfling'], 'Revenant' => [1, 'human'], 'Time raider' => [1, 'time']],
        'shadowdark' => ['Human' => [4, 'human'], 'Elf' => [1, 'elf'], 'Dwarf' => [1, 'dwarf'], 'Halfling' => [1, 'halfling'], 'Goblin' => [1, 'goblin'], 'Half-orc' => [1, 'human orc']],
    ];

    /** @return list<array{name:string,weight:int,female:list<string>,male:list<string>,any:list<string>,family:list<string>}> */
    public static function for(?string $system): array
    {
        $out = [];
        foreach (self::SETS[$system ?? ''] ?? self::CLASSIC as $name => [$weight, $pools]) {
            $names = fn (int $i): array => array_merge(...array_map(fn ($p) => explode(', ', self::POOLS[$p][$i]), explode(' ', $pools)));
            $out[] = ['name' => $name, 'weight' => $weight, 'female' => $names(0), 'male' => $names(1), 'any' => [], 'family' => $names(2)];
        }
        return $out;
    }
}
