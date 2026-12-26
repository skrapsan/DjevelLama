<?php use DjevelLama\Notes\Types; ?>
<div class="head"><h1><?= e($ctx['name']) ?></h1>
<?php if ($ctx['can_edit']): ?><a class="button" href="<?= url("/c/{$ctx['slug']}/new") ?>">New note</a><?php endif ?></div>
<?php if ($ctx['summary']): ?><p class="lead"><?= nl2br(e($ctx['summary'])) ?></p><?php endif ?>
<?php if (!$recent): ?>
<p><?= $ctx['can_edit'] ? 'This campaign has no notes yet. A good first note is the place where the story starts.' : 'Nothing has been revealed yet. Notes appear here as your game master reveals them.' ?></p>
<?php if ($ctx['can_edit']): ?><p><a href="<?= url("/c/{$ctx['slug']}/new?type=location") ?>">Create a location</a></p><?php endif ?>
<?php else: ?>
<h2>Recently changed</h2>
<ul class="notes">
<?php foreach ($recent as $n): ?><li><a href="<?= url("/c/{$ctx['slug']}/note/{$n['uid']}") ?>"><?= icon($n['type']) ?> <?= e($n['title']) ?></a> <span><?= e(ucfirst(Types::singular($n['type']))) ?></span></li><?php endforeach ?>
</ul>
<h2>All notes</h2>
<ul class="counts">
<?php foreach ($counts as $t => $count): if ($count): ?><li><a href="<?= url("/c/{$ctx['slug']}/type/$t") ?>"><?= e(Types::plural($t)) ?></a> <?= $count ?></li><?php endif; endforeach ?>
</ul>
<?php endif ?>
