<?php
// Run with: php tests/unit.php   (no database needed)
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use DjevelLama\Db;
use DjevelLama\Notes\{Document, Encounter, Fields, Fight, Markdown, NoteException, PlainText, Secrets, StandardTags, Systems, Types, WikiLinks, WorldFiles};

$fail = 0;
$check = function (string $name, bool $ok) use (&$fail): void {
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    $fail += (int) !$ok;
};
/** Text outside every secret block: what a player with no reveals would get. */
$public = fn (string $body): string => implode('|', array_map(fn ($n) => $n['text'] ?? '', Secrets::parse($body)));

$check('secret is removed', !str_contains($public("a\n:::secret T {#abcdef}\nHUSH\n:::\nb"), 'HUSH') && str_contains($public("a\n:::secret\nx\n:::\nb"), 'b'));
$check('unclosed secret hides the rest', !str_contains($public("a\n:::secret\nHUSH"), 'HUSH'));
$check('nested secret does not end the outer one', !str_contains($public(":::secret A\nx\n:::secret B\ny\n:::\nHUSH\n:::"), 'HUSH'));
$check('::: in a code fence does not close', !str_contains($public(":::secret\n```\n:::\n```\nHUSH\n:::"), 'HUSH'));
$check('secret opened inside a code fence is hidden', !str_contains($public("```\n:::secret\nHUSH\n:::\n```"), 'HUSH'));
foreach (['- :::secret x', '> :::secret x', '   ::: secret x', '::::SECRET x', '      :::secret x'] as $open) {
    $check("sloppy opener is hidden: $open", !str_contains($public("$open\nHUSH\n:::"), 'HUSH'));
}
$check('Windows line endings', !str_contains($public("a\r\n:::secret\r\nHUSH\r\n:::\r\nb"), 'HUSH'));

$keyed = Secrets::ensureKeys(":::secret A\n:::\n:::secret B {#aaaaaa}\n:::\n:::secret C {#aaaaaa}\n:::");
preg_match_all('/\{#(\w+)\}/', $keyed, $m);
$check('every secret gets a unique key', count(array_unique($m[1])) === 3 && $m[1][1] === 'aaaaaa');
$check('keys are stable', Secrets::ensureKeys($keyed) === $keyed);
$dup = Secrets::parse(":::secret {#aaaaaa}\na\n:::\n:::secret {#aaaaaa}\nb\n:::");
$check('a duplicated key cannot be revealed', $dup[1]['key'] === Secrets::UNKEYED);

foreach (['15 (natural armor)' => 15.0, '1/4 (50 XP)' => .25, '½' => .5, '7/10' => 7.0, '1,800 XP' => 1800.0, '−2' => -2.0, '+5' => 5.0, 'CR5' => 5.0, 'low-5' => 5.0, '2.5 lb.' => 2.5, 'none' => null, str_repeat('9', 400) => null] as $text => $n) {
    $check('the number in ' . mb_substr((string) $text, 0, 20), Fields::number((string) $text) === $n);
}
$names = [];
foreach (Systems::all() as $id => $set) {
    foreach ($set['types'] as $type => $groups) {
        $fields = array_map(Fields::key(...), array_merge(...array_column($groups, 'fields')));
        if (!Types::valid($type) || count(array_unique($fields)) !== count($fields) || count(array_unique(array_column($groups, 'name'))) !== count($groups)) {
            $names[] = "$id $type";
        }
    }
}
$check('no ready-made set has a field twice ' . implode(', ', $names), $names === []);
$check('merging fields', Fields::merge(['a' => ['X' => '1', 'Y' => '2'], 'b' => ['Z' => '3']], ['a' => ['x' => '4', 'Y' => '']]) === ['a' => ['x' => '4'], 'b' => ['Z' => '3']]);

// A damaged file must hide what is in the fields, never open it.
$data = sys_get_temp_dir() . '/dl' . bin2hex(random_bytes(4));
mkdir("$data/worlds/w/.fields", 0777, true);
$item = function (string $yaml) use ($data): array {
    file_put_contents("$data/worlds/w/.fields/dnd5e.yaml", $yaml);
    $fields = new Fields((new ReflectionClass(Db::class))->newInstanceWithoutConstructor(), new WorldFiles($data));
    return $fields->sets(['world_slug' => 'w'])['dnd5e'];
};
foreach (['{{{', 'text', '', 'types: 3', 'types: {item: 7}', "types: {item: [{name: A, fields: [Cost]}]}\n\xFF"] as $yaml) {
    $check('no fields from a damaged file: ' . json_encode($yaml, JSON_INVALID_UTF8_SUBSTITUTE), ($item($yaml)['types']['item'] ?? []) === []);
}
$check('only a clear "open: true" opens a group', $item('types: {item: [{name: A, open: "yes", fields: [Cost]}]}')['types']['item'][0]['open'] === false);
$check('what is no name is left out', $item('types: {item: [{name: A, open: true, fields: [Cost, {a: 1}, null, cost]}]}')['types']['item'] === [['name' => 'A', 'open' => true, 'fields' => ['Cost']]]);
$check('the other types stay', count($item('types: {item: []}')['types']['opponent']) === 3);
unlink("$data/worlds/w/.fields/dnd5e.yaml");
array_map('rmdir', ["$data/worlds/w/.fields", "$data/worlds/w", "$data/worlds", $data]);

$bad = array_filter(array_keys(Types::ALL), fn ($t) => StandardTags::for($t) !== (new Document(['x' => implode(',', array_map('mb_strtolower', StandardTags::for($t)))], ''))->list('x'));
$check('standard tags are saved as they are written ' . implode(', ', $bad), $bad === []);

$md = new Markdown();
$html = fn (string $s): string => $md->html($s, fn ($n) => $n === 'Hidden' ? null : ["/x/$n", 'wikilink']);
$check('wikilink', $html('[[Inn]]') === "<p><a class=\"wikilink\" href=\"/x/Inn\">Inn</a></p>\n");
$check('label and heading', str_contains($html('[[Inn#Bar|the bar]]'), '>the bar</a>'));
$check('unresolved link is plain text', $html('[[Hidden|x]]') === "<p>x</p>\n");
$check('no links in code', str_contains($html('`[[Inn]]`'), '<code>[[Inn]]</code>'));
$check('HTML is escaped', !str_contains($html('<script>1</script> <img src=x onerror=1>'), '<script') && !str_contains($html('<img src=x>'), '<img'));
$check('javascript links are dropped', !str_contains($html('[a](javascript:alert(1))'), 'javascript:'));
$check('label is escaped', !str_contains($html('[[Inn|<b>x</b>]]'), '<b>'));
$check('link names', $md->references('[[Ål]] [[folder/Inn|x]] `[[No]] ![[no.png]]` ![[Pics/Mørk.PNG|40]]') === [['ål', 'inn'], ['mørk.png']]);
$check('name key', WikiLinks::key('  The   INN ') === 'the inn');

$raw = "---\ntitle: Kåre\ncustom: { a: [1, 2] }\nborn: 2026-01-02\ntags: [npc, '#dead']\n---\n\nText\n---\nmore\n";
$d = Document::parse($raw);
$check('front matter', $d->meta['title'] === 'Kåre' && $d->list('tags') === ['npc', 'dead'] && $d->body === "Text\n---\nmore\n");
$again = Document::parse($d->toString());
$check('unknown properties survive', $again->meta === $d->meta && $again->meta['born'] === '2026-01-02' && $again->body === $d->body);
$check('no front matter', Document::parse("Just text")->body === 'Just text');

$row = fn ($uid, $parent) => ['uid' => $uid, 'parent_uid' => $parent, 'title' => "Note $uid"];
$tree = new DjevelLama\Notes\Tree([$row('10', null), $row('9', null), $row('a', '9'), $row('b', 'a'), $row('c', 'gone'), $row('x', 'y'), $row('y', 'x')]);
$titles = fn (array $l) => implode(' ', array_column($l, 'uid'));
$check('tree: natural order, unknown parent at the top', str_starts_with($titles($tree->children()), '9 10 c'));
$o = fn ($uid, $order) => $row($uid, null) + ['sort_order' => $order];
$check('tree: placed notes first, then by title', $titles((new DjevelLama\Notes\Tree([$o('a', null), $o('b', 9), $o('c', 5)]))->children()) === 'c b a');
$check('tree: path from the top', array_map('strval', array_keys($tree->ancestors('b'))) === ['9', 'a']);
$check('tree: a loop still shows every note once', count($tree->flat()) === 7);
$check('tree: a branch can be left out', count($tree->flat('9')) === 4);

$pic = fn (string $s): string => $md->html($s, fn ($n) => null, fn ($n) => $n === 'gone.png' ? null : ['/i/1', 400, 200]);
$check('picture with a width and a description', str_contains($pic('![[a b.png|A "tavern"|100]]'), '<img width="100" height="50" loading="lazy" src="/i/1" alt="A &quot;tavern&quot;" />'));
$check('missing picture shows nothing', $pic('x![[gone.png]]') === "<p>x</p>\n");
$check('picture names stay out of search', DjevelLama\Notes\ImageEmbeds::strip('a ![[Traitor Duke.PNG|A man|300]] b') === 'a |A man b');
$check('picture placement', str_contains($pic('![[a.png|Right|100|A man]]'), '<a class="picture is-right" href="/i/1"><img width="100" height="50" loading="lazy" src="/i/1" alt="A man" /></a>') && str_contains($pic('![[a.png|centre]]'), 'is-center') && !str_contains($pic('![[a.png|left hand]]'), 'is-'));
use DjevelLama\Notes\Hints;
$check('hints: lines and headings under construction are left out', preg_replace('/\n{2,}/', "\n\n", Hints::strip("A\n\n## Goals\n- {{one}}\n- Two\n\n## People\n### Boss\n{{who}}\n\n### Rest\n\n## End\n")) === "A\n\n## Goals\n- Two\n\n## End\n");
$check('hints: code and empty headings stay', Hints::strip($code = "## A\n```\n{{x}}\n```\n## B\n{{}} { {c} }") === $code && Hints::count("{{a}}\n# B\n1. {{b}} {{c}}") === 2);
foreach (DjevelLama\Notes\Types::ALL as $type => $t) {
    $left = '';
    DjevelLama\Notes\Secrets::walk(DjevelLama\Notes\Secrets::parse($t[3]), function ($n) use (&$left) { $left .= Hints::strip($n['text'] ?? ''); });
    $check("built-in template for $type shows no hints", !str_contains($left, '{{') && !str_contains(str_replace(['3 x {{[[Name]]}}'], '', $left), '**'));
}

$seg = fn (int $marker, string $d): string => "\xFF" . chr($marker) . pack('n', strlen($d) + 2) . $d;
$tiff = "II*\0" . pack('V', 8) . pack('v', 2) . pack('vvVV', 0x0112, 3, 1, 6) . pack('vvVV', 0x8825, 4, 1, 38) . pack('V', 0) . 'GPSDATA';
$jpeg = "\xFF\xD8" . $seg(0xE0, "JFIF\0rest") . $seg(0xE1, "Exif\0\0" . $tiff) . $seg(0xE1, 'http://ns.adobe.com/xap/ GPSDATA') . $seg(0xED, 'GPSDATA') . $seg(0xFE, 'GPSDATA') . $seg(0xDB, 'table') . "\xFF\xDAscan\xFF\xD9";
$clean = DjevelLama\Notes\ImageCleaner::clean($jpeg, 'image/jpeg');
$check('photo: location is removed, picture is kept', !str_contains($clean, 'GPSDATA') && str_contains($clean, 'table') && str_ends_with($clean, "\xFF\xDAscan\xFF\xD9"));
$check('photo: direction is kept', str_contains($clean, "\x01\x12\x00\x03\x00\x00\x00\x01\x00\x06"));
$pins = DjevelLama\Notes\Pins::read(DjevelLama\Notes\Document::parse("---\npins:\n  - {x: 10, y: 120.456, label: Camp}\n  - {id: p00ab12, x: 1, y: 2, note: Inn, label: A  b}\n  - {x: 5, y: 5, note: [a], label: Oops}\n  - {x: a, y: 1}\n  - nonsense\n---\n")->meta);
$check('pins: hand-written ones get an id, bad ones are left out', count($pins) === 2 && preg_match('/^p[0-9a-f]{6}$/', (string) array_key_first($pins)) && reset($pins)['y'] === 100.0 && $pins['p00ab12'] === ['x' => 1.0, 'y' => 2.0, 'note' => 'Inn', 'label' => 'A b', 'hidden' => false]);
$hid = fn (string $v): bool => array_first(DjevelLama\Notes\Pins::read(DjevelLama\Notes\Document::parse("---\npins: [{x: 1, y: 1, label: a, hidden: $v}]\n---\n")->meta))['hidden'];
$check('pins: only a clear false shows a pin marked hidden', $hid('true') && $hid('no idea') && $hid('') && $hid('0') && !$hid('false'));
$check('pins: written and read back unchanged', DjevelLama\Notes\Pins::read(DjevelLama\Notes\Document::parse((new DjevelLama\Notes\Document(['pins' => DjevelLama\Notes\Pins::write($pins)], ''))->toString())->meta) === $pins);
use DjevelLama\Notes\Calendar;
$own = Calendar::preset('own');
$bad = [];
foreach (['-0300-03-01', '0000-02-29', '0001-01-01', '1582-06-03', '1900-02-28', '2000-02-29', '2024-12-31', '2026-12-27'] as $day) {
    $at = new DateTimeImmutable("$day 00:00 UTC");
    $want = array_map('intval', [$at->format('Y'), $at->format('n'), $at->format('j')]);
    $number = intdiv($at->getTimestamp() - new DateTimeImmutable('0001-01-01 00:00 UTC')->getTimestamp(), 86400);
    if ($own->number($want) !== $number || $own->date($number) !== $want || $own->weekday($want) !== (int) $at->format('N') - 1) {
        $bad[] = $day;
    }
}
$check('calendar: ours agrees with PHP, also before year 1' . implode(' ', $bad), !$bad);
$check('calendar: real full moons', $own->moons([1999, 12, 22])[0]['mark'] === 'full' && $own->moons([2024, 2, 24])[0]['mark'] === 'full');
$check('calendar: 29 February only in leap years', $own->valid([2024, 2, 29]) && !$own->valid([2023, 2, 29]) && !$own->valid([1900, 2, 29]) && !$own->valid([2024, 13, 1]) && !$own->valid([2024, 1, 0]));
$odd = Calendar::create(['months' => [['name' => 'Yearstart', 'days' => 1, 'festival' => true], ['name' => 'Hammer', 'days' => 30], ['name' => 'Midwinter', 'days' => 1, 'festival' => true],
    ['name' => 'Shieldmeet', 'days' => 0, 'leap' => 1, 'festival' => true], ['name' => 'Alturiak', 'days' => 30]], 'weekdays' => range('a', 'j'), 'leap' => ['every' => 4],
    'moons' => [['name' => 'Selune', 'cycle' => 30.4375, 'full' => [1, 2, 1]]], 'suffix' => 'DR']);
$check('calendar: every day has one number', array_all(range(-3000, 3000), fn ($n) => $odd->number($odd->date($n)) === $n && $odd->valid($odd->date($n))));
$check('calendar: festival days are outside the week', $odd->weekday([1, 3, 1]) === null && $odd->weekday([1, 2, 1]) === 0 && $odd->weekday([1, 5, 1]) === 0 && $odd->weekday([4, 5, 1]) === 0);
$check('calendar: festival in leap years only', $odd->add([4, 3, 1], 1) === [4, 4, 1] && $odd->add([5, 3, 1], 1) === [5, 5, 1] && $odd->add([5, 5, 1], -1) === [5, 3, 1]);
$check('calendar: written out', $odd->format([1492, 3, 1], true) === 'Midwinter 1492 DR' && $odd->format([1492, 2, 3], true) === 'c, 3 Hammer 1492 DR');
$check('calendar: festival days are on the page of the month before', $odd->page(4, 4) === ['month' => 2, 'before' => [1], 'after' => [3, 4]] && $odd->page(5, 5) === ['month' => 5, 'before' => [], 'after' => []] && $odd->turn(4, 5, 1) === [5, 2] && $odd->turn(4, 2, -1) === [3, 5]);
$full = array_sum(array_map(fn ($n) => (int) ($odd->moons($odd->date($n))[0]['mark'] === 'full'), range(0, 30437)));
$check('calendar: one full moon per cycle', abs($full - 1000) <= 1);
$check('calendar: written and read back unchanged', Calendar::create(DjevelLama\Notes\Document::parse((new DjevelLama\Notes\Document(['calendar' => $odd->toArray()], ''))->toString())->meta['calendar']) == $odd);
$refused = function (array $in): bool {
    try {
        Calendar::create($in);
        return false;
    } catch (DjevelLama\Notes\NoteException) {
        return true;
    }
};
$ok = ['name' => 'A', 'days' => 30];
$check('calendar: impossible rules are refused', $refused([]) && $refused(['months' => [['name' => 'A', 'days' => 0]]]) && $refused(['months' => [$ok + ['festival' => true]]]) && $refused(['months' => [$ok, ['name' => 'B', 'days' => 'x']]])
    && $refused(['months' => [$ok], 'moons' => [['name' => 'M', 'cycle' => 0]]]) && $refused(['months' => [$ok], 'moons' => [['name' => 'M', 'cycle' => 28, 'full' => [1, 2, 1]]]]) && !$refused(['months' => [$ok]]));
use DjevelLama\Notes\{CampaignDate, NoteDate};
$at = fn (array $start, ?array $end = null, bool $yearly = false) => new NoteDate('abcdefghijkl', $start, $end ?? $start, $yearly);
$n = $odd->number(...);
$check('dates: written out', $at([1492, 2, 3], [1492, 2, 7])->format($odd) === '3–7 Hammer 1492 DR, 5 days' && $at([1492, 2, 28], [1492, 5, 3])->format($odd) === '28 Hammer – 3 Alturiak 1492 DR, 8 days'
    && $at([1492, 5, 30], [1493, 1, 1])->format($odd) === '30 Alturiak 1492 DR – Yearstart 1493 DR, 2 days' && $at([1492, 2, 3])->format($odd) === 'c, 3 Hammer 1492 DR');
$check('dates: across a new year, found from both sides', $at([3, 5, 29], [4, 2, 2])->between($odd, $n([4, 2, 2]), $n([4, 2, 9])) === [[$n([3, 5, 29]), $n([4, 2, 2])]] && $at([3, 5, 29], [4, 2, 2])->between($odd, $n([4, 2, 3]), $n([4, 2, 9])) === []);
$check('dates: every year, but not before the first', count($at([3, 5, 29], [4, 2, 2], true)->between($odd, $n([1, 1, 1]), $n([9, 1, 1]))) === 6 && $at([3, 2, 1], null, true)->between($odd, $n([2, 2, 1]), $n([2, 2, 1])) === []);
$check('dates: every leap year', count($at([4, 4, 1], null, true)->between($odd, $n([4, 1, 1]), $n([12, 5, 30]))) === 3);
$check('dates: last day follows the calendar in leap years', $at([2023, 2, 20], [2023, 3, 3], true)->between($own, $own->number([2024, 3, 3]), $own->number([2024, 3, 9])) === [[$own->number([2024, 2, 20]), $own->number([2024, 3, 3])]]);
$check('dates: days that are gone are nowhere', !$at([2023, 2, 29])->fits($own) && !$at([2023, 0, 1])->fits($own) && !$at([2023, 2, 9], [2023, 2, 8])->fits($own) && $at([2023, 0, 1])->between($own, 0, 999999) === []);
$round = fn (NoteDate $d) => NoteDate::read(DjevelLama\Notes\Document::parse((new DjevelLama\Notes\Document(['game_date' => $d->toArray()], ''))->toString())->meta) == $d;
$check('dates: written and read back unchanged', $round($at([-5, 2, 3])) && $round($at([5, 2, 3], [6, 1, 1], true)));
$check('dates: nonsense is not a date', array_all(['2024-01-01', [], ['calendar' => 'abcdefghijkl', 'start' => [1, 2]], ['calendar' => '../../../etc', 'start' => [1, 2, 3]], ['calendar' => 'abcdefghijkl', 'start' => [1, 'x', 3]]], fn ($d) => NoteDate::read(['game_date' => $d]) === null));
use DjevelLama\Notes\SameDay;
$simple = Calendar::preset('simple');
$net = ['own' => ['calendar' => $own, 'same' => null], 'simple' => ['calendar' => $simple, 'same' => new SameDay([1, 1, 1], 'own', [2026, 1, 1])], 'odd' => ['calendar' => $odd, 'same' => new SameDay([1492, 2, 1], 'simple', [1, 2, 1])],
    'alone' => ['calendar' => $simple, 'same' => new SameDay([1, 1, 31], 'own', [1, 1, 1])]];
$off = SameDay::offsets($net, 'own');
$check('links: from calendar to calendar, through another', $own->date($simple->number([1, 12, 30]) + $off['simple']) === [2026, 12, 26] && $own->date($odd->number([1492, 2, 2]) + $off['odd']) === [2026, 2, 1]);
$check('links: the same both ways, and only with days that exist', SameDay::offsets($net, 'odd')['own'] === -$off['odd'] && array_keys($off) === ['own', 'simple', 'odd'] && SameDay::offsets($net, 'alone') === ['alone' => 0]);
$link = new SameDay([5, 2, 3], 'abcdefghijkl', [-7, 1, 9]);
$check('links: written, read and moved', SameDay::read(DjevelLama\Notes\Document::parse((new DjevelLama\Notes\Document(['same_day' => $link->toArray()], ''))->toString())->meta) == $link && SameDay::read(['same_day' => 'x']) === null
    && $link->monthsMoved('own', 'abcdefghijkl', [1 => 4])->toArray() === ['date' => [5, 2, 3], 'calendar' => 'abcdefghijkl', 'other' => [-7, 4, 9]] && $link->monthsMoved('own', 'own', [])->date === [5, 0, 3]);
$e = fn (int $a, int $b) => ['first' => $a, 'last' => $b];
$check('dates: overlapping events get their own lines', CampaignDate::lines([$e(1, 5), $e(1, 2), $e(3, 3), $e(5, 6), $e(6, 7)]) === [[$e(1, 5), $e(6, 7)], [$e(1, 2), $e(3, 3), $e(5, 6)]]);
use DjevelLama\Notes\Mentions;
$mentions = (new ReflectionClass(Mentions::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(Mentions::class, 'markdown'))->setValue($mentions, new Markdown());
$linked = function (string $body, array $names = ['Black Ice Castle', 'The Keep', 'Ice'], array $props = []) use ($mentions): string {
    $doc = new Document($props ? ['properties' => $props] : [], $body);
    (new ReflectionMethod($mentions, 'apply'))->invoke($mentions, $doc, $mentions->in($doc, $names));
    return $doc->body . ($props ? json_encode($doc->meta['properties'], JSON_UNESCAPED_UNICODE) : '');
};
$check('mentions: names, aliases and other capitals', $linked("To Black Ice Castle's gate, black  ice castle or the keep.\n# Ice") === "To [[Black Ice Castle]]'s gate, [[black  ice castle]] or [[the keep]].\n# [[Ice]]");
$check('mentions: only whole words', $linked('Iceland, nice, ice_x, Æice, The Keeper, Ice2') === 'Iceland, nice, ice_x, Æice, The Keeper, Ice2' && $linked('Åsgård, Åsgårds', ['Åsgård']) === '[[Åsgård]], Åsgårds');
$same = ['`Ice` and ``a ` Ice``', "```\nIce\n```", "~~~\nIce\n", '[[Ice]] [[x|Ice]] [[Ice#a|b]] ![[Ice.png|Ice]]', '[Ice](https://x.no/Ice) [Ice][a]', 'https://x.no/Ice/ www.x.no/Ice <https://x.no/Ice>', "[Ice]: https://x.no\n\n[Ice]",
    "    Ice in code", '1. {{Ice}} Ice', ":::secret Ice {#abcd}\nx\n:::", '![Ice](a.png)', "[The Ice\nis](https://x.no)"];
$check('mentions: code, links, addresses, hints and titles of secrets are left alone', array_filter($same, fn ($s) => $linked($s) !== $s) === []);
$check('mentions: the rest of such a note is still found', $linked("`Ice` Ice\n\n    Ice\n\n[Ice] <b>Ice</b>\n\n| a | b |\n| - | - |\n| Ice | *Ice* |\n\n:::secret A {#abcd}\n> Ice\n:::") === "`Ice` [[Ice]]\n\n    Ice\n\n[[[Ice]]] <b>[[Ice]]</b>\n\n| a | b |\n| - | - |\n| [[Ice]] | *[[Ice]]* |\n\n:::secret A {#abcd}\n> [[Ice]]\n:::");
$check('mentions: in properties, not in their names or hints', $linked('', props: ['Ice' => 'North of Ice', 'b' => '{{Ice}}', 'c' => ['Ice'], '7' => 'Ice']) === '{"Ice":"North of [[Ice]]","b":"{{Ice}}","c":["Ice"],"7":"[[Ice]]"}');
$check('mentions: odd names are only text', $linked('A.B (c) + $x* AxB', ['A.B', '(c) + $x*']) === '[[A.B]] [[(c) + $x*]] AxB');
// Stands in for PHP's mail() on a web host that does not let a site choose the return address.
eval('namespace DjevelLama; function mail(...$a) { $GLOBALS["mails"][] = $a; return count($a) < 5 ? $GLOBALS["accepts"] : throw new \TypeError("null given"); }');
$settings = (new ReflectionClass(DjevelLama\Settings::class))->newInstanceWithoutConstructor();
(new ReflectionProperty($settings, 'all'))->setValue($settings, ['mail_from' => 'gm@example.com']);
$mails = [];
$accepts = true;
$sent = (new DjevelLama\Mailer($settings))->send('to@example.com', 'Hi', 'Text');
$check('email: sent once when the web host refuses a return address', $sent && count($mails) === 2 && count($mails[1]) === 4 && $mails[1] === array_slice(array_values($mails[0]), 0, 4) && $mails[1][3]['From'] === 'DjevelLama <gm@example.com>');

$foes = [['note' => 'Goblin', 'count' => 3], ['note' => 'Ogre', 'count' => 1]];
$check('encounter: reads what the form writes', Encounter::check(Encounter::fromForm(['[[Goblin|goblins]]', ' ', 'Ogre', ['x']], ['3', '9', '', '1'])) === $foes && Encounter::read(['opponents' => $foes]) === $foes);
$check('encounter: reads files written by hand', Encounter::read(['opponents' => ['[[Goblin]]', ['note' => 'Ogre', 'count' => 'many'], ['count' => 2], 'a|b', ['note' => 12, 'count' => 5000], ['note' => ['x']]]])
    === [['note' => 'Goblin', 'count' => 1], ['note' => 'Ogre', 'count' => 1], ['note' => '12', 'count' => 999]] && Encounter::read(['opponents' => 'Goblin']) === []);
foreach ([['Goblin', '0'], ['Goblin', '1.5'], ['Goblin', 'x'], ['a]b', '1'], ['Goblin', '1000']] as [$name, $count]) {
    try {
        Encounter::check(Encounter::fromForm([$name], [$count]));
        $check("encounter: refuses $count $name", false);
    } catch (NoteException) {
        $check("encounter: refuses $count $name", true);
    }
}
foreach (Systems::all() as $id => $set) {
    $check("totals: $id has the fields it adds up", $set['totals'] && !array_diff($set['totals'], Fields::fieldsOf($set, 'opponent')));
}

$fight = new Fight();
$fight->add(['name' => 'Alice', 'user' => 7, 'see' => 'name']);
$fight->add(['name' => 'Goblin', 'title' => 'Goblin', 'uid' => 'gob', 'health' => 7, 'max' => 7, 'bonus' => 2.0], 2);
$fight->add(['name' => 'Ogre', 'title' => 'Ogre', 'uid' => 'ogre']);
$names = fn (Fight $f): string => implode(',', array_column($f->rows, 'name'));
$row = fn (Fight $f, string $id): array => array_find($f->rows, fn ($r) => $r['id'] === $id);
$sees = function (Fight $f, array $known = []): string {
    $o = $f->order(fn ($r) => in_array($r['uid'], $known, true) ? $r['title'] : null);
    return $o === null ? 'nothing' : $o['round'] . ' ' . implode(',', array_map(fn ($r) => $r['name'] . ($r['now'] ? '*' : ''), $o['rows']));
};
$form = fn (Fight $f, array $change = []): array => array_map(fn ($r) => ($change[$r['id']] ?? []) + ['name' => $r['name'], 'init' => (string) $r['init'], 'health' => (string) $r['health'], 'conditions' => $r['conditions'], 'see' => $r['see']] + ($r['out'] ? ['out' => '1'] : []), array_column($f->rows, null, 'id'));
$check('fight: numbers those of a kind', $names($fight) === 'Alice,Goblin 1,Goblin 2,Ogre' && $sees($fight) === 'nothing');
$fight->write($form($fight, ['f1' => ['init' => '14,5'], 'f4' => ['init' => '12']]));
$dice = [13];
$fight->roll(function () use (&$dice) { return array_shift($dice); });
$check('fight: one roll for each kind, with its bonus', $row($fight, 'f2')['init'] === 15.0 && $row($fight, 'f3')['init'] === 15.0 && $row($fight, 'f4')['init'] === 12.0);
$fight->begin();
$check('fight: begins with the highest', $names($fight) === 'Goblin 1,Goblin 2,Alice,Ogre' && $sees($fight) === '1 Unknown*,Unknown,Alice,Unknown' && $sees($fight, ['gob']) === '1 Goblin 1*,Goblin 2,Alice,Unknown');
$fight->step(-1);
$check('fight: nothing comes before the first turn', $fight->round === 1 && $fight->turn === 'f2');
foreach ([1, 1, 1, 1] as $by) { $fight->step($by); }
$check('fight: a new round', $fight->round === 2 && $fight->turn === 'f2');
$fight->step(-1);
$check('fight: back to the round before', $fight->round === 1 && $fight->turn === 'f4');
$fight->write($form($fight, ['f2' => ['health' => '-9'], 'f3' => ['health' => '+5'], 'f4' => ['health' => '30', 'see' => 'hidden']]));
$check('fight: health is changed or set', [$row($fight, 'f2')['health'], $row($fight, 'f3')['health'], $row($fight, 'f4')['health'], $row($fight, 'f4')['max'], $row($fight, 'f2')['max']] === [0, 12, 30, 30, 7]);
$check('fight: a hidden turn does not show', $sees($fight) === '1 Unknown,Unknown,Alice*');
$fight->write($form($fight, ['f2' => ['see' => 'hidden']]));
$fight->step(1);
$check('fight: nor does a hidden turn first in the round', $fight->round === 2 && $sees($fight) === '1 Unknown,Alice*');
$fight->write($form($fight, ['f2' => ['name' => ''], 'f3' => ['out' => '1']]));
$check('fight: the turn of one who is removed goes on', $fight->round === 2 && $fight->turn === 'f3' && $names($fight) === 'Goblin 2,Alice,Ogre');
$fight->step(1);
$check('fight: those who are out are passed over', $fight->turn === 'f1' && $sees($fight) === '2 Alice*');
$fight->add(['name' => 'Goblin', 'title' => 'Goblin', 'uid' => 'gob']);
$fight->move('f5', -1);
$check('fight: late arrivals', $names($fight) === 'Goblin 2,Alice,Goblin 3,Ogre' && Fight::fromJson($fight->toJson())->toJson() === $fight->toJson());
$before = $fight->toJson();
foreach ([['f5', 'health', '-3'], ['f4', 'health', 'many'], ['f4', 'init', 'x'], ['f4', 'conditions', str_repeat('x', 201)]] as [$id, $k, $v]) {
    try {
        $fight->write($form($fight, [$id => [$k => $v]]));
        $check("fight: refuses $k", false);
    } catch (NoteException) {
        $check("fight: refuses $k " . substr($v, 0, 5) . ' and changes nothing', $fight->toJson() === $before);
    }
}
$fight->write($form($fight, array_fill_keys(['f1', 'f3', 'f4', 'f5'], ['name' => ''])));
$fight->step(1);
$check('fight: can be empty', $fight->rows === [] && $fight->turn === '' && $sees($fight) === '2 ');

$plain = fn (string $s): string => PlainText::clean($s, fn ($n) => ['inn' => 'The Inn', 'nick' => 'Olga'][strtolower($n)] ?? null, fn ($n) => $n === 'a.png' ? 'Picture 1.png' : null);
$check('links in plain text only tell what readers see', $plain('[[inn]] [[INN#Hush|here]] [[nick]] [[Hush|a man]] [[Seen]]') === '[[The Inn|inn]] [[The Inn|here]] [[Olga|nick]] a man Seen');
$check('pictures get their new names', $plain('![[a.png|left|200]] ![[HUSH.png|x]]') === '![[Picture 1.png|left|200]] ');
foreach (['[//]: # (HUSH)', "[//]: # (HUSH)\n[//]: # (HUSH)", "> [//]: #\n> \"HUSH\"", '[x]: <HUSH>', "[a][x]\n\n[x]: /u\n\n[x]: /HUSH", "```js HUSH\ncode\n```", "~~~ js HUSH\ncode\n~~~", "- [c]: HUSH 'HUSH'"] as $i => $text) {
    $check("what Markdown does not show is left out $i", !str_contains($plain($text), 'HUSH'));
}
$check('what it shows is kept', $plain("[a][x] `b`\n\n[x]: /u \"T\"\n\n```js\ncode x\n```") === "[a][x] `b`\n\n[x]: /u \"T\"\n\n```js\ncode x\n```");

$check('spare .htaccess matches the real one', file_get_contents(__DIR__ . '/../src/htaccess.txt') === file_get_contents(__DIR__ . '/../.htaccess'));

preg_match_all('/CREATE TABLE (?:IF NOT EXISTS )?\{(\w+)\}/', implode("\n", array_map(file_get_contents(...), glob(__DIR__ . '/../migrations/*.sql'))), $made);
$backed = [...DjevelLama\Backup::TABLES, ...DjevelLama\Backup::LEFT_OUT];
$check('a backup has every table, or leaves it out on purpose', array_diff($made[1], $backed) === [] && array_values(array_diff($backed, $made[1])) === ['migrations']);

// The randomizer
use DjevelLama\Tables\{Defaults, Mix, Names, Roller};
$lists = ['low' => ['name' => 'Low', 'entries' => ['High', 'Medium *3', 'Low *6']], 'loop' => ['name' => 'Loop', 'entries' => ['{Loop}{Loop}{loop}']], 'mixed' => ['name' => 'Mixed', 'entries' => ['{2d6+3}|{d4}|{3-12}|{player}|{Low}|{unknown}|{{hint}}|{Name: elf}']], 'none' => ['name' => 'None', 'entries' => []]];
$roller = fn (array $players = ['Ada'], ?string $system = null): Roller => new Roller($lists, Names::for($system), $players, new Random\Randomizer(new Random\Engine\Mt19937(7)));
$r = $roller();
$got = array_count_values(array_map(fn () => $r->on('low'), range(1, 5000)));
$check('lines come up as often as they say', array_keys($got) != [] && abs($got['High'] - 500) < 100 && abs($got['Medium'] - 1500) < 150 && abs($got['Low'] - 3000) < 180);
$ok = true;
for ($i = 0; $i < 300; $i++) {
    $r = new Roller($lists, Names::for(null), ['Ada']);
    $x = explode('|', $r->on('mixed'));
    $ok = $ok && $x[0] >= 5 && $x[0] <= 15 && $x[1] >= 1 && $x[1] <= 4 && $x[2] >= 3 && $x[2] <= 12 && $x[3] === 'Ada' && in_array($x[4], ['High', 'Medium', 'Low'], true) && $x[5] === '{unknown}' && $x[6] === '{{hint}}' && str_contains($x[7], ' ');
}
$check('dice, numbers, players, names and other tables are filled in', $ok);
$check('tables that roll on themselves stop', strlen($roller()->on('loop')) <= 1000 && $roller()->on('none') === '' && $roller()->on('missing') === '');
$check('without players it still makes sense', str_contains($roller([])->on('mixed'), 'one of the characters'));
$elves = array_column(Names::for(null), null, 'name')['Elf'];
$check('names follow the ancestry and the gender', in_array(explode(' ', $roller()->name('elf', 'Female'))[0], $elves['female'], true) && in_array(explode(' ', $roller()->name('ELF', 'male'))[0], $elves['male'], true) && $roller()->name('Something else', '') !== '');
$check('every game system has ancestries with names', array_all([null, 'own', ...array_keys(Systems::all())], fn ($s) => count(Names::for($s)) > 5 && array_all(Names::for($s), fn ($a) => count($a['female']) > 7 && count($a['male']) > 7 && count($a['family']) > 3)));
$check('a mix follows the number of players', Mix::read('Elite and guards = 1 elite, players-2 standard', 5) === ['name' => 'Elite and guards', 'parts' => [['kind' => 'elite', 'count' => 1], ['kind' => 'standard', 'count' => 3]]]
    && Mix::read('players*4 mooks', 3)['parts'] === [['kind' => 'minion', 'count' => 12]] && Mix::read('players/2 elites', 5)['parts'][0]['count'] === 3 && Mix::read('players-4 standard, 1 solo', 2)['parts'] === [['kind' => 'solo', 'count' => 1]]);
$throws = function (callable $f): bool { try { $f(); return false; } catch (NoteException) { return true; } };
$check('other text is not a mix', array_all(['many elites', '1 dragon', '', '= ', '1 elite,'], fn ($m) => $throws(fn () => Mix::read($m, 4))));
$check('the ready-made mixes all work', array_all(Defaults::ALL['mix'][3], fn ($m) => array_all(range(1, 12), fn ($p) => count(Mix::read(Roller::line($m)[0], $p)['parts']) > 0)));
$check('the ready-made lists are complete', array_all(Defaults::NPC, fn ($id) => Defaults::label($id) !== '') && count(Defaults::ALL['profession'][3]) === 19 && count(Defaults::ALL['encounter-goal'][3]) === 12);

// Themes: every text has to be readable, in light and in dark
use DjevelLama\Themes;
$css = fn (string $f): array => preg_match('/:root \{(.*?)\n\}/s', file_get_contents(__DIR__ . "/../assets/$f"), $m) && preg_match_all('/^\s*--([a-z-]+): ([^;]+);/m', $m[1], $v) ? array_combine($v[1], $v[2]) : [];
$light = function (string $hex): float {
    [$r, $g, $b] = array_map(fn ($x) => ($x = hexdec($x) / 255) <= 0.04045 ? $x / 12.92 : (($x + 0.055) / 1.055) ** 2.4, str_split(substr($hex, 1, 6), 2));
    return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
};
$contrast = function (array $names, string $a, string $b, int $dark) use ($light): float {
    $hex = function (string $name) use ($names, $dark): string {
        for ($v = "var(--$name)"; preg_match('/^var\(--([a-z-]+)\)$/', $v, $m);) { $v = $names[$m[1]]; }
        return preg_match('/^light-dark\((#\w+), (#\w+)\)$/', $v, $m) ? $m[1 + $dark] : $v;
    };
    [$x, $y] = [$light($hex($a)), $light($hex($b))];
    return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
};
$pairs = ['ink' => 'page raised quote hidden-ground revealed-ground some-ground everyone-ground campaign-ground hover', 'heading' => 'page raised', 'quiet' => 'page raised', 'link' => 'page raised quote', 'hidden' => 'page raised hidden-ground',
    'revealed' => 'page raised revealed-ground', 'some' => 'page raised some-ground', 'everyone' => 'page raised everyone-ground', 'on-rail' => 'rail', 'rail-ink' => 'rail', 'rail-mark' => 'rail', 'on-accent' => 'accent accent-hover', 'on-mark' => 'mark', 'on-campaign' => 'campaign'];
$bad = [];
foreach (array_keys(Themes::ALL) as $id) {
    $names = ($id === Themes::PLAIN ? [] : $css("themes/$id.css")) + $css('app.css');
    foreach ($pairs as $text => $grounds) {
        foreach (explode(' ', $grounds) as $ground) {
            foreach ([0, 1] as $dark) {
                $least = $id === 'high-contrast' ? 7 : 4.5;
                if (($c = $contrast($names, $text, $ground, $dark)) < $least) {
                    $bad[] = sprintf('%s %s on %s, %s: %.1f', $id, $text, $ground, $dark ? 'dark' : 'light', $c);
                }
            }
        }
    }
}
$check('all themes are easy to read ' . implode('; ', $bad), $bad === []);
$check('themes only change names that exist', array_all(array_diff(array_keys(Themes::ALL), [Themes::PLAIN]), fn ($id) => array_diff_key($css("themes/$id.css"), $css('app.css')) === []));
$check('fonts of the themes are here', array_all(glob(__DIR__ . '/../assets/themes/*.css'), fn ($f) => preg_match_all('/url\((.*?)\)/', file_get_contents($f), $m) && array_all($m[1], fn ($u) => is_file(dirname($f) . "/$u"))));
$check('themes follow the person, campaign, world and site, in that order', Themes::for(['theme' => 'starship', 'world_theme' => 'old-manuscript'], ['theme' => 'high-contrast'], 'old-school-blue') === 'high-contrast'
    && Themes::for(['theme' => 'starship', 'world_theme' => 'old-manuscript'], ['theme' => null], '') === 'starship' && Themes::for(['theme' => null, 'world_theme' => 'old-manuscript'], null, '') === 'old-manuscript'
    && Themes::for(['campaign' => ['theme' => 'starship'], 'theme' => null], null, '') === 'starship' && Themes::for(null, null, 'old-school-blue') === 'old-school-blue' && Themes::for(['theme' => 'gone'], null, '../x') === Themes::PLAIN);

// Themes made on the site
use DjevelLama\ThemeMaker;
mt_srand(11);
$bad = [];
for ($i = 0; $i < 3000 && count($bad) < 4; $i++) {
    $c = array_map(fn () => sprintf('#%06x', mt_rand(0, 0xffffff)), ThemeMaker::COLOURS);
    if ($i % 2) { // colours that someone could really choose: clear text on a pale or dark page
        $c['page'] = sprintf($i % 4 === 1 ? '#%02x%02x%02x' : '#%02x%02x%02x', ...array_map(fn () => $i % 4 === 1 ? mt_rand(215, 255) : mt_rand(0, 45), [1, 2, 3]));
        $c['ink'] = $i % 4 === 1 ? '#201810' : '#f2f2f2';
    }
    $x = ThemeMaker::colours($c);
    $must = ['on-rail' => 'rail', 'rail-ink' => 'rail', 'rail-mark' => 'rail', 'on-accent' => 'accent accent-hover', 'on-mark' => 'mark', 'on-campaign' => 'campaign'];
    if ($i % 2) {
        $must += ['ink' => 'page raised hover quote campaign-ground hidden-ground revealed-ground some-ground everyone-ground', 'quiet' => 'page raised', 'hidden' => 'page raised hidden-ground', 'revealed' => 'page raised revealed-ground', 'some' => 'page raised some-ground', 'everyone' => 'page raised everyone-ground'];
    }
    foreach ($must as $text => $grounds) {
        foreach (explode(' ', $grounds) as $g) {
            if (ThemeMaker::contrast($x[$text], $x[$g]) < 4.5) {
                $bad[] = "$text {$x[$text]} on $g {$x[$g]}, page {$c['page']}";
            }
        }
    }
}
$check('what is worked out from any colours can be read ' . implode('; ', $bad), $bad === []);
$plain = ThemeMaker::from(Themes::PLAIN);
$check('every name of a made theme is one that app.css has, and no colour is left out', array_diff_key(ThemeMaker::values($plain, ''), $css('app.css')) === [] && array_diff_key($css('app.css'), ThemeMaker::values($plain, '')) === []);
$check('one can start from every ready-made theme', array_all(array_keys(Themes::ALL), fn ($id) => ThemeMaker::warnings(ThemeMaker::from($id)) === [] && array_all([...ThemeMaker::from($id)['light'], ...ThemeMaker::from($id)['dark']], fn ($v) => (bool) preg_match('/^#[0-9a-f]{6}$/D', $v))));
$evil = ThemeMaker::clean(['light' => ['page' => 'red;} body{display:none', 'ink' => "#ffffff\n", 'link' => ['x']], 'dark' => 'x', 'mode' => '</style>', 'headings' => 'url(x)', 'clear' => '999', 'picture' => '../x'], $plain);
$check('nothing but colours and known choices gets into a style sheet', $evil === $plain);
$t = ThemeMaker::clean(['light' => ['ink' => '#dddddd', 'link' => '#2b4a9b']], $plain);
$check('text that is hard to read is pointed out', count(ThemeMaker::warnings($t)) === 1 && str_contains(ThemeMaker::warnings($t)[0], 'Light: text is hard to read') && ThemeMaker::warnings(['mode' => 'dark'] + $t) === []);
$check('also where a picture makes it so', ThemeMaker::warnings(['picture' => 'x', 'clear' => '10'] + $plain) === [] && str_contains(implode(ThemeMaker::warnings(['picture' => 'x', 'clear' => '60'] + $plain)), 'the picture is at its darkest'));
$faces = fn (string $f): array => preg_match_all('/^@font-face.*$/m', file_get_contents($f), $m) ? $m[0] : [];
$check('the editor has all fonts of the themes', array_diff(array_merge(...array_map($faces, glob(__DIR__ . '/../assets/themes/*[!s].css'))), $faces(__DIR__ . '/../assets/themes/fonts.css')) === []);

// Style sheets in theme packages
use DjevelLama\{StyleSheet, ThemePackages};
$sheet = function (string $css): ?string {
    try {
        return StyleSheet::read($css, fn ($p) => $p === 'a b.png' || $p === 'f.woff2' ? 'X' : throw new DjevelLama\Notes\NoteException('missing'));
    } catch (DjevelLama\Notes\NoteException) {
        return null;
    }
};
$good = ['a{color:red}' => 'a{color:red}', "a{background:URL( './a%20b.png' )}" => 'a{background:url("X")}', '@font-face{src:url(f.woff2?#iefix) format("woff2")}' => '@font-face{src:url("X") format("woff2")}', 'a{fill:url(#x)}' => 'a{fill:url("#x")}',
    'a::after{content:"\\2605 } ( https://x"}' => 'a::after{content:"\\2605 } ( https://x"}', "/* url(https://x) { */\na/**/{}" => "/**/\na/**/{}", '@media (width>9px){a>b{top:calc(1px + (2px))}}' => '@media (width>9px){a>b{top:calc(1px + (2px))}}',
    "a{b:url('data:image/svg+xml,<svg xmlns=\"x\"/>')}" => 'a{b:url("data:image/svg+xml,<svg xmlns=%22x%22/>")}', '@charset "UTF-8";a{}' => 'a{}'];
$wrong = array_filter($good, fn ($to, $css) => $sheet($css) !== $to, ARRAY_FILTER_USE_BOTH);
$check('ordinary style sheets can be used ' . json_encode($wrong), $wrong === []);
$evil = ['a{b:url(https://x/)}', 'a{b:url("//x/y.png")}', 'a{b:url(/logout)}', 'a{b:url(\\68ttps://x)}', 'a{b:u\\72l(https://x)}', 'a{b:url("https:\\2f/x")}', '@import "https://x";', '@IMPORT url(f.woff2);', '@\\69mport "x";', 'a{b:image-set("https://x" 1x)}',
    'a{b:-WEBKIT-image-set("https://x" 1x)}', 'a{b:src("https://x")}', 'a{b:image("https://x")}', '<!--url(https://x)-->', 'a{}-->', 'a{b:url(missing.png)}', 'a{b:url(../../config/config.php)}', 'a{b:url(data:text/css,x)}', 'a{b:url(javascript:x)}', 'a{b:url(f.woff2}',
    'a{b:"x' . "\n" . 'url(https://x)"}', 'a{', 'a}', 'a{(})', '/* x', "a\x00{}", "a{b:'\xff'}", '@namespace url(https://x);', 'a{b:url(/**/https://x)}', "a{b:url(\u{a0}https://x)}", 'a{b:url()}', "a{b:url(ht\ntps://x)}", '@document url(f.woff2){}'];
$check('nothing in them can reach another place ' . json_encode($through = array_filter($evil, fn ($css) => $sheet($css) !== null)), $through === []);
$check('a quote cannot end an address early', $sheet("a{b:url('data:image/png,x\") ; } @import \"https://x\"; (')}") === 'a{b:url("data:image/png,x%22) ; } @import %22https://x%22; (")}');
$check('every ready-made theme can be made a package again', array_all(array_keys(Themes::ALL), function ($id) {
    $tmp = sys_get_temp_dir() . '/dl-pack-' . bin2hex(random_bytes(4));
    mkdir($tmp);
    $zip = new ReflectionProperty(DjevelLama\Zip::class, 'out');
    $z = ThemePackages::example($id);
    $z->finish();
    rewind($f = $zip->getValue($z));
    file_put_contents("$tmp/x.zip", stream_get_contents($f));
    $p = new ThemePackages($tmp);
    $t = $p->get($p->install("$tmp/x.zip", 'x.zip', false));
    DjevelLama\Notes\WorldFiles::removeTree($tmp);
    return $t['name'] === 'My ' . Themes::ALL[$id][0] && $t['warnings'] === [] && $t['light'] === ThemeMaker::from($id)['light'] && $t['dark'] === ThemeMaker::from($id)['dark'];
}));

$doc = fn (string $s) => DjevelLama\Notes\Document::parse($s);
$check('a text without properties is the same when read again', array_all(["A\n", "---\nx: y\n---\nA\n", "- a\n- b\n\n---\n\nend\n"], fn ($b) => ($d = $doc(new DjevelLama\Notes\Document([], $b)->toString()))->meta === [] && $d->body === $b));
$check('what an old version wrote wrongly is mended', $doc("---\n{}---\n\n---\n{}---\n\nA\n\n---\nB\n")->body === "A\n\n---\nB\n" && $doc("---\n{}---\n\n---\ntags: [x]\n---\n\nA")->list('tags') === ['x']);

$md = new DjevelLama\Notes\Markdown();
$html = fn (string $s) => preg_replace('/\s*\n\s*/', '', $md->html($s, fn ($n) => null));
$check('boxes', $html("> [!note] Fine *print*\n> text\n>\n> - a") === '<div class="box is-note"><p class="box-title">Fine <em>print</em></p><p>text</p><ul><li>a</li></ul></div>'
    && $html("> [!read-aloud]\n> The door") === '<div class="box is-read"><p class="box-title">Read aloud</p><p>The door</p></div>'
    && $html("> [!WARNING] Only this") === '<div class="box is-warning"><p class="box-title">Only this</p></div>'
    && $html("> [!my kind]\n>\n> x") === '<div class="box is-note"><p class="box-title">My kind</p><p>x</p></div>');
$check('boxes that fold', $html("> [!rules]- A\n> b") === '<details class="box is-rules"><summary class="box-title">A</summary><p>b</p></details>' && str_contains($html("> [!rules]+ A\n> b"), '<details class="box is-rules" open>'));
$check('boxes in lists and boxes', str_contains($html("- > [!note] A\n  > b"), '<li><div class="box is-note">') && substr_count($html("> [!note] A\n> b\n>\n> > [!rules] C\n> > d"), 'class="box ') === 2);
$check('quotes that are not boxes', array_all(['> \[!note] a', '> a [!note] b', '> a\n>\n> [!note] b', '[!note] a', '> [!] a', '> [! x] a', '> **[!note]** a'], fn ($s) => !str_contains($html(str_replace('\n', "\n", $s)), 'box')));
$check('nothing in a box becomes HTML', !preg_match('/<(script|b)>/', $html("> [!<b>] x\n\n> [!note] <script>\n> <b>")));
$check('links in a box are found', $md->references("> [!note] [[A]]\n> [[B]]")[0] === ['a', 'b']);
$check('the code of a box is not searched', DjevelLama\Notes\Boxes::strip("> [!note]- A\n> b [!x]\n- > [!rules] C\n[!d]") === "> A\n> b [!x]\n- > C\n[!d]");

echo $fail ? "$fail failed\n" : "All passed\n";
exit($fail ? 1 : 0);
