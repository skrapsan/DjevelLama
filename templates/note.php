<?php use DjevelLama\Controllers\NoteController; use DjevelLama\Notes\{Reveals, Types}; ?>
<article class="note">
  <?php $path = $tree->ancestors($note['uid']); if ($path || isset($ctx['campaign'])): ?>
  <nav class="path" aria-label="Parent notes"><ol><?php if (isset($ctx['campaign'])): ?><li><a href="<?= url("/{$ctx['path']}") ?>"><?= e($ctx['name']) ?></a></li><?php endif; foreach ($path as $p): ?><li><a href="<?= url("/{$ctx['path']}/note/{$p['uid']}") ?>"><?= icon($p['type'], true) ?> <?= e($p['title']) ?></a></li><?php endforeach ?></ol></nav>
  <?php endif ?>
  <header class="head">
    <div><h1><?= icon($note['type']) ?> <?= e($note['title']) ?></h1>
    <p class="quiet"><?= e(ucfirst(Types::singular($note['type']))) ?><?php if ($ctx['can_edit'] && !$ctx['is_world']): ?>, <?= $note['campaign_id'] === null ? 'shared by every campaign in ' . e($ctx['world_name']) : 'only in this campaign' ?><?php endif ?></p></div>
    <?php if ($ctx['can_reveal'] && ($ctx['edits_library'] ?? false)): ?><a class="button second" href="<?= url("/w/{$ctx['world_slug']}/note/{$note['uid']}/edit") ?>">Edit in the library</a><?php endif ?>
    <?php if ($ctx['can_edit']): ?><a class="button" href="<?= url("/{$ctx['path']}/note/{$note['uid']}/edit") ?>">Edit</a><?php endif ?>
  </header>
  <?php require __DIR__ . '/note_places.php' ?>
  <?php if ($map): ?><div class="map-area"><?php require __DIR__ . '/map.php' ?></div>
  <?php elseif ($note['type'] === 'map' && $ctx['can_edit']): ?><p class="map-area">This map has no picture yet. <a href="<?= url("/{$ctx['path']}/note/{$note['uid']}/edit") ?>">Choose one</a>, and then you can put pins on it.</p>
  <?php endif ?>
  <?php if ($cal): ?><div class="map-area"><?php require __DIR__ . '/calendar.php' ?></div><?php endif ?>
  <div class="prose"><?php if ($foes): require __DIR__ . '/opponents.php'; elseif ($note['type'] === 'encounter' && $ctx['can_edit']): ?><p class="quiet">No opponents have been added. <a href="<?= url("/{$ctx['path']}/note/{$note['uid']}/edit") ?>">Add them in the editor</a> to see their totals.</p><?php endif; if ($note['type'] === 'encounter' && $ctx['can_reveal'] && !$ctx['is_world']): ?><form method="post" class="to-fight" action="<?= url('/' . ($ctx['campaign']['path'] ?? $ctx['path']) . '/fight') ?>"><?= csrf() ?><input type="hidden" name="note" value="<?= e($note['uid']) ?>"><button class="second">Set up the fight</button></form><?php endif; $stat = 'open'; require __DIR__ . '/stats.php' ?><?= $body ?><?php $stat = 'hidden'; require __DIR__ . '/stats.php' ?><?php if ($hints): ?><p class="quiet">This note has <?= $hints === 1 ? 'one hint' : "$hints hints" ?> from its template left to fill in. Only <a href="<?= url("/{$ctx['path']}/note/{$note['uid']}/edit") ?>">the editor</a> shows them.</p><?php endif ?></div>
  <aside>
    <?php if ($ctx['is_world'] && $ctx['is_library']): ?>
    <section><h2>Read it in</h2><?php if ($campaigns): ?><ul><?php foreach ($campaigns as $x): ?><li><a href="<?= url("/c/{$x['slug']}/rules/{$ctx['world_slug']}/note/{$note['uid']}") ?>"><?= e($x['name']) ?></a></li><?php endforeach ?></ul><?php else: ?><p class="quiet">Players see it in campaigns that use this library, as their game masters decide.</p><?php endif ?></section>
    <?php elseif ($ctx['can_reveal'] && in_array($note['type'], $ctx['open_types'] ?? [], true)): ?>
    <section class="visibility is-revealed to-party"><h2>Open to players</h2><p><?= e(Types::plural($note['type'])) ?> in this library can be read by everyone in the campaign.<?php if ($ctx['role'] === 'gm'): ?> <a href="<?= url("/{$ctx['campaign']['path']}/rules") ?>">Change</a><?php endif ?></p></section>
    <?php elseif ($ctx['is_world']): ?>
    <section class="visibility <?= Reveals::look($to = $reveals[''] ?? []) ?>"><h2>This note is</h2><?= NoteController::revealControl($ctx, $note['uid'], '', $to) ?></section>
    <section><h2>Reveal it in</h2><?php if ($campaigns): ?><ul><?php foreach ($campaigns as $x): ?><li><a href="<?= url("/c/{$x['slug']}/note/{$note['uid']}") ?>"><?= e($x['name']) ?></a></li><?php endforeach ?></ul><?php else: ?><p class="quiet">Players see it once a game master reveals it in their campaign.</p><?php endif ?></section>
    <?php elseif ($ctx['can_reveal']): $to = $reveals[''] ?? []; ?>
    <section class="visibility <?= Reveals::look($to) ?>"><h2>This note is</h2><?= NoteController::revealControl($ctx, $note['uid'], '', $to) ?></section>
    <?php endif ?>
    <?php if ($ctx['can_reveal'] && isset($ctx['campaign'])): ?>
    <section><h2>Your own version</h2><details><summary>Copy it to change it</summary><form method="post" class="stack" action="<?= url("/{$ctx['path']}/note/{$note['uid']}/copy") ?>"><?= csrf() ?>
      <label>Copy to <select name="scope"><option value="world"><?= e($ctx['campaign']['world_name']) ?>, for all its campaigns</option><option value="campaign">This campaign only</option></select></label>
      <button>Copy</button></form></details></section>
    <?php endif ?>
    <?php if ($giveTo): ?>
    <section><h2>Use it in other worlds</h2><details><summary>Copy it to a library</summary><form method="post" class="stack" action="<?= url("/{$ctx['path']}/note/{$note['uid']}/library") ?>"><?= csrf() ?>
      <label>Rules library <select name="library"><?php foreach ($giveTo as $l): ?><option value="<?= (int) $l['id'] ?>"><?= e($l['name']) ?></option><?php endforeach ?></select></label>
      <small>Secrets come along. Game masters who use the library can read them.</small>
      <button>Copy</button></form></details></section>
    <?php endif ?>
    <?php if ($map && ($map['pins'] || $ctx['can_edit'])): $pinBase = "/{$ctx['path']}/note/{$note['uid']}/pin"; ?>
    <section class="on-map"><h2>On this map</h2>
    <?php if ($map['pins']): ?><ul><?php foreach ($map['pins'] as $id => $p): ?><li><?php if ($p['url']): ?><a href="<?= e($p['url']) ?>"><?= $p['type'] ? icon($p['type'], true) . ' ' : '' ?><?= e($p['title']) ?></a><?php else: ?><?= e($p['title']) ?><?php endif ?><?php if ($ctx['can_edit'] || $ctx['can_reveal']): ?>
      <div class="pin-info <?= $p['state'] ?>"><?php if ($p['to'] !== null && $ctx['can_reveal']): ?><?= NoteController::revealControl($ctx, $note['uid'], $id, $p['to']) ?><?php endif ?>
      <small><?= $p['state'] === 'is-missing' ? 'Not written yet.' : ($p['note_hidden'] ? 'Its note is hidden.' : ($p['to'] !== null ? ($ctx['can_reveal'] ? '' : 'Hidden until a game master reveals it.') : ($p['note'] === '' ? 'Everyone who sees the map.' : 'Revealed with its note.'))) ?><?php if ($ctx['can_edit']): ?> <a href="<?= url("$pinBase/$id") ?>">Change<span class="unseen"> <?= e($p['title']) ?></span></a><?php endif ?></small></div><?php endif ?></li><?php endforeach ?></ul><?php endif ?>
    <?php if ($ctx['can_edit']): ?><a href="<?= url($pinBase) ?>">Add a pin</a><?php endif ?></section>
    <?php endif ?>
    <?php $children = $tree->children($note['uid']); if ($children || $ctx['can_edit']): ?>
    <section><h2>Child notes</h2>
    <?php if ($children): ?><ul><?php foreach ($children as $n): ?><li><a href="<?= url("/{$ctx['path']}/note/{$n['uid']}") ?>"><?= icon($n['type'], true) ?> <?= e($n['title']) ?></a></li><?php endforeach ?></ul><?php endif ?>
    <?php if ($ctx['can_edit']): ?><a href="<?= url("/{$ctx['path']}/new?parent={$note['uid']}") ?>">Add a child note</a><?php endif ?></section>
    <?php endif ?>
    <?php if ($props): ?>
    <section><h2>Properties</h2><dl><?php foreach ($props as $k => $v): ?><dt><?= e($k) ?></dt><dd><?= $v ?></dd><?php endforeach ?></dl></section>
    <?php endif ?>
    <?php if ($tags = $doc->list('tags')): ?>
    <section><h2>Tags</h2><p><?php foreach ($tags as $t): ?><a href="<?= url('/' . ($ctx['campaign']['path'] ?? $ctx['path']) . '/search?q=' . rawurlencode("#$t")) ?>">#<?= e($t) ?></a> <?php endforeach ?></p></section>
    <?php endif ?>
    <?php if ($note['type'] !== 'map' && $onMaps): ?>
    <section><h2>Show on map</h2><ul><?php foreach ($onMaps as $m): ?><li><?= $mapLink($m) ?></li><?php endforeach ?></ul></section>
    <?php endif ?>
    <section><h2>Linked from</h2>
    <?php if ($backlinks): ?><ul><?php foreach ($backlinks as $b): ?><li><a href="<?= url(note_path($ctx, $b)) ?>"><?= icon($b['type'], true) ?> <?= e($b['title']) ?></a></li><?php endforeach ?></ul>
    <?php else: ?><p class="quiet">No other notes link here<?= $ctx['can_edit'] || $ctx['can_reveal'] ? '' : ' that you know of' ?>.</p><?php endif ?>
    <?php if ($ctx['can_edit']): ?><a href="<?= url("/{$ctx['path']}/note/{$note['uid']}/mentions") ?>">Find missing links</a><?php endif ?></section>
    <?php if ($note['type'] !== 'calendar'): ?><section><a href="<?= url("/{$ctx['path']}/note/{$note['uid']}/print") ?>">Print<?= $foes ? ' with opponents' : '' ?></a></section><?php endif ?>
    <?php if ($ctx['can_edit']): ?><section><a href="<?= url("/{$ctx['path']}/note/{$note['uid']}/history") ?>">Earlier versions</a></section><?php endif ?>
  </aside>
  <?php if ($comments !== null) { require __DIR__ . '/comments.php'; } ?>
</article>
