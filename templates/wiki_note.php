<?php use DjevelLama\Notes\Types; $children = $wiki['tree']->children($note['uid']); $tags = $doc->list('tags'); ?>
<article class="note">
  <?php if ($path = $wiki['tree']->ancestors($note['uid'])): ?>
  <nav class="path" aria-label="Parent notes"><ol><?php foreach ($path as $p): ?><li><a href="<?= $href($p) ?>"><?= icon($p['type'], true) ?> <?= e($p['title']) ?></a></li><?php endforeach ?></ol></nav>
  <?php endif ?>
  <header class="head"><div><h1><?= icon($note['type']) ?> <?= e($note['title']) ?></h1><p class="quiet"><?= e(ucfirst(Types::singular($note['type']))) ?></p></div></header>
  <div class="prose"><?= $body ?></div>
  <?php if ($children || $props || $tags || $backlinks): ?>
  <aside>
    <?php if ($children): ?><section><h2>Child notes</h2><ul><?php foreach ($children as $n): ?><li><a href="<?= $href($n) ?>"><?= icon($n['type'], true) ?> <?= e($n['title']) ?></a></li><?php endforeach ?></ul></section><?php endif ?>
    <?php if ($props): ?><section><h2>Properties</h2><dl><?php foreach ($props as $k => $v): ?><dt><?= e($k) ?></dt><dd><?= $v ?></dd><?php endforeach ?></dl></section><?php endif ?>
    <?php if ($tags): ?><section><h2>Tags</h2><p><?php foreach ($tags as $t): ?><a href="<?= url("/{$wiki['main_path']}/search?q=" . rawurlencode("#$t")) ?>">#<?= e($t) ?></a> <?php endforeach ?></p></section><?php endif ?>
    <?php if ($backlinks): ?><section><h2>Linked from</h2><ul><?php foreach ($backlinks as $b): ?><li><a href="<?= $href($b) ?>"><?= icon($b['type'], true) ?> <?= e($b['title']) ?></a></li><?php endforeach ?></ul></section><?php endif ?>
  </aside>
  <?php endif ?>
</article>
