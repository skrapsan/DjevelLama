<?php // A note on its own, ready for paper. An encounter has its opponents after it.
use DjevelLama\Notes\Types;
foreach ($parts as $i => $p): ['note' => $note, 'ctx' => $ctx, 'stats' => $stats, 'body' => $body, 'props' => $props, 'map' => $map] = $p; ?>
<article class="note <?= $i ? 'foe' : 'first' ?>">
<<?= $i ? 'h2' : 'h1' ?>><?= icon($note['type']) ?> <?= e($note['title']) ?></<?= $i ? 'h2' : 'h1' ?>>
<div class="prose">
<?php if ($map): ?><div class="map-area"><?php $choices = []; require __DIR__ . '/map.php' ?></div>
<?php if ($map['pins']): ?><ul><?php foreach ($map['pins'] as $pin): ?><li><?= e($pin['title']) ?></li><?php endforeach ?></ul><?php endif; endif ?>
<?php if (!$i && $foes) { require __DIR__ . '/opponents.php'; } ?>
<?php $stat = 'open'; require __DIR__ . '/stats.php' ?><?= $body ?><?php $stat = 'hidden'; require __DIR__ . '/stats.php' ?></div>
<?php if ($props): ?><dl class="props"><?php foreach ($props as $k => $v): ?><div><dt><?= e($k) ?></dt> <dd><?= $v ?></dd></div><?php endforeach ?></dl><?php endif ?>
</article>
<?php endforeach ?>
