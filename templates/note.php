<?php use DjevelLama\Controllers\NoteController; use DjevelLama\Notes\Types; ?>
<article class="note">
  <?php if ($path = $tree->ancestors($note['uid'])): ?>
  <nav class="path" aria-label="Parent notes"><ol><?php foreach ($path as $p): ?><li><a href="<?= url("/c/{$ctx['slug']}/note/{$p['uid']}") ?>"><?= icon($p['type'], true) ?> <?= e($p['title']) ?></a></li><?php endforeach ?></ol></nav>
  <?php endif ?>
  <header class="head">
    <div><h1><?= icon($note['type']) ?> <?= e($note['title']) ?></h1>
    <p class="quiet"><?= e(ucfirst(Types::singular($note['type']))) ?><?php if ($ctx['can_edit']): ?>, <?= $note['campaign_id'] === null ? 'shared by every campaign in ' . e($ctx['world_name']) : 'only in this campaign' ?><?php endif ?></p></div>
    <?php if ($ctx['can_edit']): ?><a class="button" href="<?= url("/c/{$ctx['slug']}/note/{$note['uid']}/edit") ?>">Edit</a><?php endif ?>
  </header>
  <div class="prose"><?= $body ?></div>
  <aside>
    <?php if ($ctx['can_edit']): $to = $reveals[''] ?? []; ?>
    <section class="visibility <?= $to ? 'is-revealed' : 'is-hidden' ?>"><h2>This note is</h2><?= NoteController::revealControl($ctx, $note['uid'], '', $to) ?></section>
    <?php endif ?>
    <?php $children = $tree->children($note['uid']); if ($children || $ctx['can_edit']): ?>
    <section><h2>Child notes</h2>
    <?php if ($children): ?><ul><?php foreach ($children as $n): ?><li><a href="<?= url("/c/{$ctx['slug']}/note/{$n['uid']}") ?>"><?= icon($n['type'], true) ?> <?= e($n['title']) ?></a></li><?php endforeach ?></ul><?php endif ?>
    <?php if ($ctx['can_edit']): ?><a href="<?= url("/c/{$ctx['slug']}/new?parent={$note['uid']}") ?>">Add a child note</a><?php endif ?></section>
    <?php endif ?>
    <?php if ($props): ?>
    <section><h2>Properties</h2><dl><?php foreach ($props as $k => $v): ?><dt><?= e($k) ?></dt><dd><?= $v ?></dd><?php endforeach ?></dl></section>
    <?php endif ?>
    <?php if ($tags = $doc->list('tags')): ?>
    <section><h2>Tags</h2><p><?php foreach ($tags as $t): ?><a href="<?= url("/c/{$ctx['slug']}/search?q=" . rawurlencode("#$t")) ?>">#<?= e($t) ?></a> <?php endforeach ?></p></section>
    <?php endif ?>
    <section><h2>Linked from</h2>
    <?php if ($backlinks): ?><ul><?php foreach ($backlinks as $b): ?><li><a href="<?= url("/c/{$ctx['slug']}/note/{$b['uid']}") ?>"><?= icon($b['type'], true) ?> <?= e($b['title']) ?></a></li><?php endforeach ?></ul>
    <?php else: ?><p class="quiet">No other notes link here<?= $ctx['can_edit'] ? '' : ' that you know of' ?>.</p><?php endif ?></section>
    <?php if ($ctx['can_edit']): ?><section><a href="<?= url("/c/{$ctx['slug']}/note/{$note['uid']}/history") ?>">Earlier versions</a></section><?php endif ?>
  </aside>
</article>
