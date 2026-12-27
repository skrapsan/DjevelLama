<?php
// Run with: php tests/unit.php   (no database needed)
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use DjevelLama\Notes\{Document, Markdown, Secrets, WikiLinks};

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
$check('picture names stay out of search', DjevelLama\Notes\ImageEmbeds::strip('a ![[Traitor Duke.PNG|A man|300]] b') === 'a |A man|300 b');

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
$check('spare .htaccess matches the real one', file_get_contents(__DIR__ . '/../src/htaccess.txt') === file_get_contents(__DIR__ . '/../.htaccess'));

echo $fail ? "$fail failed\n" : "All passed\n";
exit($fail ? 1 : 0);
