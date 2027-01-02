<div class="narrow">
<h1><?= e($world['name']) ?> is imported</h1>
<ul class="done"><?php foreach ($campaigns as $x): ?><li><a href="<?= url("/c/{$x['slug']}") ?>">Open the campaign <?= e($x['name']) ?></a></li><?php endforeach ?>
<li><a href="<?= url("/w/{$world['world_slug']}") ?>">Open the <?= $isLibrary ? 'library' : 'world' ?> <?= e($world['name']) ?></a></li>
<?php foreach ($libraries as $x): ?><li><a href="<?= url("/w/{$x['world_slug']}") ?>">Open the library <?= e($x['name']) ?></a></li><?php endforeach ?></ul>
<?php if ($asked): ?><p><?= e(implode(', ', $asked)) ?> <?= count($asked) === 1 ? 'is' : 'are' ?> asked to join on the front page, and <?= count($asked) === 1 ? 'becomes a member' : 'become members' ?> after saying yes.</p><?php endif ?>
<?php if ($left['entries'] || $left['comments']): ?><p>Left out, since you chose no account for their writers: <?= $left['entries'] ? $left['entries'] . ($left['entries'] === 1 ? ' journal entry' : ' journal entries') : '' ?><?= $left['entries'] && $left['comments'] ? ' and ' : '' ?><?= $left['comments'] ? $left['comments'] . ($left['comments'] === 1 ? ' comment' : ' comments') : '' ?>.</p><?php endif ?>
<?php if ($warnings): ?><h2>Look at these</h2><ul><?php foreach (array_slice($warnings, 0, 100) as $x): ?><li><?= e($x) ?></li><?php endforeach ?></ul><?php if (count($warnings) > 100): ?><p>And <?= count($warnings) - 100 ?> more.</p><?php endif; endif ?>
</div>
