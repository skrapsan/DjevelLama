<?php use DjevelLama\Controllers\NoteController; use DjevelLama\Notes\Types; ?>
<article class="note">
  <?php if ($path = $tree->ancestors($note['uid'])): ?>
  <nav class="path" aria-label="Parent notes"><ol><?php foreach ($path as $p): ?><li><a href="<?= url("/{$ctx['path']}/note/{$p['uid']}") ?>"><?= icon($p['type'], true) ?> <?= e($p['title']) ?></a></li><?php endforeach ?></ol></nav>
  <?php endif ?>
  <header class="head">
    <div><h1><?= icon($note['type']) ?> <?= e($note['title']) ?></h1>
    <p class="quiet"><?= e(ucfirst(Types::singular($note['type']))) ?><?php if ($ctx['can_edit'] && !$ctx['is_world']): ?>, <?= $note['campaign_id'] === null ? 'shared by every campaign in ' . e($ctx['world_name']) : 'only in this campaign' ?><?php endif ?></p></div>
    <?php if ($ctx['can_edit']): ?><a class="button" href="<?= url("/{$ctx['path']}/note/{$note['uid']}/edit") ?>">Edit</a><?php endif ?>
  </header>
  <?php if ($when || $played): ?><div class="when">
    <?php if ($when): ?><p><?php if ($when['text'] !== ''): ?><?= icon('calendar') ?> <a href="<?= url($when['url']) ?>"><?= e($when['text']) ?></a><?php else: ?><span class="error">Its date no longer exists in <?= e($when['note']['title']) ?>.</span> <a href="<?= url("/{$ctx['path']}/note/{$note['uid']}/edit") ?>">Set it again</a><?php endif ?>
    <?php foreach ($when['also'] as $a): ?><small><?= e($a['text']) ?> in <a href="<?= url("/{$ctx['path']}/note/{$a['note']['uid']}?year={$a['start'][0]}&month={$a['start'][1]}&day={$a['start'][2]}#calendar") ?>"><?= e($a['note']['title']) ?></a></small><?php endforeach ?>
    <?php if ($when['closed'] && $when['text'] !== ''): ?><small>Players see this date once you reveal <a href="<?= url("/{$ctx['path']}/note/{$when['note']['uid']}") ?>"><?= e($when['note']['title']) ?></a>.</small><?php endif ?></p><?php endif ?>
    <?php if ($played): ?><p class="quiet">Played <?= $played->format('j F Y') ?></p><?php endif ?></div><?php endif ?>
  <?php $mapLink = fn (array $m): string => '<a href="' . url("/{$ctx['path']}/note/{$m['uid']}#{$m['pin']}") . '">' . icon('map') . ' ' . e($m['title']) . '</a>'; ?>
  <?php if ($note['type'] === 'map' && $onMaps): ?><nav class="larger" aria-label="Larger maps"><span>Zoom out to</span><ul><?php foreach ($onMaps as $m): ?><li><?= $mapLink($m) ?></li><?php endforeach ?></ul></nav><?php endif ?>
  <?php if ($map): ?><div class="map-area"><?php require __DIR__ . '/map.php' ?></div>
  <?php elseif ($note['type'] === 'map' && $ctx['can_edit']): ?><p class="map-area">This map has no picture yet. <a href="<?= url("/{$ctx['path']}/note/{$note['uid']}/edit") ?>">Choose one</a>, and then you can put pins on it.</p>
  <?php endif ?>
  <?php if ($cal): ?><div class="map-area"><?php require __DIR__ . '/calendar.php' ?></div><?php endif ?>
  <div class="prose"><?= $body ?><?php if ($hints): ?><p class="quiet">This note has <?= $hints === 1 ? 'one hint' : "$hints hints" ?> from its template left to fill in. Only <a href="<?= url("/{$ctx['path']}/note/{$note['uid']}/edit") ?>">the editor</a> shows them.</p><?php endif ?></div>
  <aside>
    <?php if ($ctx['is_world']): ?>
    <section class="visibility <?= ($to = $reveals[''] ?? []) ? 'is-revealed' : 'is-hidden' ?>"><h2>This note is</h2><?= NoteController::revealControl($ctx, $note['uid'], '', $to) ?></section>
    <section><h2>Reveal it in</h2><?php if ($campaigns): ?><ul><?php foreach ($campaigns as $x): ?><li><a href="<?= url("/c/{$x['slug']}/note/{$note['uid']}") ?>"><?= e($x['name']) ?></a></li><?php endforeach ?></ul><?php else: ?><p class="quiet">Players see it once a game master reveals it in their campaign.</p><?php endif ?></section>
    <?php elseif ($ctx['can_edit']): $to = $reveals[''] ?? []; ?>
    <section class="visibility <?= $to ? 'is-revealed' : 'is-hidden' ?>"><h2>This note is</h2><?= NoteController::revealControl($ctx, $note['uid'], '', $to) ?></section>
    <?php endif ?>
    <?php if ($map && ($map['pins'] || $ctx['can_edit'])): $pinBase = "/{$ctx['path']}/note/{$note['uid']}/pin"; ?>
    <section class="on-map"><h2>On this map</h2>
    <?php if ($map['pins']): ?><ul><?php foreach ($map['pins'] as $id => $p): ?><li><?php if ($p['url']): ?><a href="<?= e($p['url']) ?>"><?= $p['type'] ? icon($p['type'], true) . ' ' : '' ?><?= e($p['title']) ?></a><?php else: ?><?= e($p['title']) ?><?php endif ?><?php if ($ctx['can_edit']): ?>
      <div class="pin-info <?= $p['state'] ?>"><?php if ($p['to'] !== null): ?><?= NoteController::revealControl($ctx, $note['uid'], $id, $p['to']) ?><?php endif ?>
      <small><?= $p['state'] === 'is-missing' ? 'Not written yet.' : ($p['note_hidden'] ? 'Its note is hidden.' : ($p['to'] !== null ? '' : ($p['note'] === '' ? 'Everyone who sees the map.' : 'Revealed with its note.'))) ?> <a href="<?= url("$pinBase/$id") ?>">Change<span class="unseen"> <?= e($p['title']) ?></span></a></small></div><?php endif ?></li><?php endforeach ?></ul><?php endif ?>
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
    <section><h2>Tags</h2><p><?php foreach ($tags as $t): ?><a href="<?= url("/{$ctx['path']}/search?q=" . rawurlencode("#$t")) ?>">#<?= e($t) ?></a> <?php endforeach ?></p></section>
    <?php endif ?>
    <?php if ($note['type'] !== 'map' && $onMaps): ?>
    <section><h2>Show on map</h2><ul><?php foreach ($onMaps as $m): ?><li><?= $mapLink($m) ?></li><?php endforeach ?></ul></section>
    <?php endif ?>
    <section><h2>Linked from</h2>
    <?php if ($backlinks): ?><ul><?php foreach ($backlinks as $b): ?><li><a href="<?= url("/{$ctx['path']}/note/{$b['uid']}") ?>"><?= icon($b['type'], true) ?> <?= e($b['title']) ?></a></li><?php endforeach ?></ul>
    <?php else: ?><p class="quiet">No other notes link here<?= $ctx['can_edit'] ? '' : ' that you know of' ?>.</p><?php endif ?>
    <?php if ($ctx['can_edit']): ?><a href="<?= url("/{$ctx['path']}/note/{$note['uid']}/mentions") ?>">Find missing links</a><?php endif ?></section>
    <?php if ($ctx['can_edit']): ?><section><a href="<?= url("/{$ctx['path']}/note/{$note['uid']}/history") ?>">Earlier versions</a></section><?php endif ?>
  </aside>
</article>
