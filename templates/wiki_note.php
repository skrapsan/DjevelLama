<?php use DjevelLama\Notes\Types; $children = $wiki['tree']->children($note['uid']); $tags = $doc->list('tags'); ?>
<article class="note">
  <?php if ($path = $wiki['tree']->ancestors($note['uid'])): ?>
  <nav class="path" aria-label="Parent notes"><ol><?php foreach ($path as $p): ?><li><a href="<?= $href($p) ?>"><?= icon($p['type'], true) ?> <?= e($p['title']) ?></a></li><?php endforeach ?></ol></nav>
  <?php endif ?>
  <header class="head"><div><h1><?= icon($note['type']) ?> <?= e($note['title']) ?></h1><p class="quiet"><?= e(ucfirst(Types::singular($note['type']))) ?></p></div></header>
  <?php require __DIR__ . '/note_places.php' ?>
  <?php if ($map): ?><div class="map-area"><?php require __DIR__ . '/map.php' ?></div><?php endif ?>
  <?php if ($cal): ?><div class="map-area"><?php require __DIR__ . '/calendar.php' ?></div><?php endif ?>
  <div class="prose"><?php $stat = 'open'; require __DIR__ . '/stats.php' ?><?= $body ?><?php $stat = 'hidden'; require __DIR__ . '/stats.php' ?></div>
  <?php $pins = $map['pins'] ?? []; $shownOn = $note['type'] === 'map' ? [] : $onMaps; if ($pins || $shownOn || $children || $props || $tags || $backlinks): ?>
  <aside>
    <?php if ($pins): ?><section class="on-map"><h2>On this map</h2><ul><?php foreach ($pins as $p): ?><li><?php if ($p['url']): ?><a href="<?= e($p['url']) ?>"><?= $p['type'] ? icon($p['type'], true) . ' ' : '' ?><?= e($p['title']) ?></a><?php else: ?><?= e($p['title']) ?><?php endif ?></li><?php endforeach ?></ul></section><?php endif ?>
    <?php if ($shownOn): ?><section><h2>Show on map</h2><ul><?php foreach ($shownOn as $m): ?><li><?= $mapLink($m) ?></li><?php endforeach ?></ul></section><?php endif ?>
    <?php if ($children): ?><section><h2>Child notes</h2><ul><?php foreach ($children as $n): ?><li><a href="<?= $href($n) ?>"><?= icon($n['type'], true) ?> <?= e($n['title']) ?></a></li><?php endforeach ?></ul></section><?php endif ?>
    <?php if ($props): ?><section><h2>Properties</h2><dl><?php foreach ($props as $k => $v): ?><dt><?= e($k) ?></dt><dd><?= $v ?></dd><?php endforeach ?></dl></section><?php endif ?>
    <?php if ($tags): ?><section><h2>Tags</h2><p><?php foreach ($tags as $t): ?><a href="<?= url("/{$wiki['main_path']}/search?q=" . rawurlencode("#$t")) ?>">#<?= e($t) ?></a> <?php endforeach ?></p></section><?php endif ?>
    <?php if ($backlinks): ?><section><h2>Linked from</h2><ul><?php foreach ($backlinks as $b): ?><li><a href="<?= $href($b) ?>"><?= icon($b['type'], true) ?> <?= e($b['title']) ?></a></li><?php endforeach ?></ul></section><?php endif ?>
  </aside>
  <?php endif ?>
</article>
