<?php use DjevelLama\Notes\Types; ?>
<div class="head"><h1><?= e($title) ?></h1>
<?php if ($ctx['can_edit']): ?><a class="button" href="<?= url("/{$ctx['path']}/new?type=$type") ?>">New <?= e(Types::singular($type)) ?></a><?php endif ?></div>
<?php if (!$notes): ?>
<p><?= $ctx['can_edit'] ? 'None yet.' : 'Nothing here has been revealed yet.' ?></p>
<?php else: ?>
<ul class="notes">
<?php foreach ($notes as $n): $to = $status[$n['uid']] ?? null; ?>
  <li><a href="<?= url("/{$ctx['path']}/note/{$n['uid']}") ?>"><?= icon($n['type']) ?> <?= e($n['title']) ?></a>
  <?php if ($ctx['is_world']): ?><?php if ($to): ?><span class="mark is-revealed to-everyone">Public</span><?php endif ?>
  <?php elseif ($ctx['can_edit']): ?><span class="mark <?= $looks[$n['uid']] ?? 'is-hidden' ?>"><?= $to ? 'Revealed to ' . e($to) : 'Hidden' ?></span><?php endif ?></li>
<?php endforeach ?>
</ul>
<?php endif ?>
