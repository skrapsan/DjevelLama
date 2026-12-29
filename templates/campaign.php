<?php use DjevelLama\Notes\Types; ?>
<div class="head"><h1><?= e($ctx['name']) ?></h1>
<?php if ($ctx['can_edit']): ?><a class="button" href="<?= url("/c/{$ctx['slug']}/new") ?>">New note</a><?php endif ?></div>
<?php if ($ctx['summary']): ?><p class="lead"><?= nl2br(e($ctx['summary'])) ?></p><?php endif ?>
<ul class="members" aria-label="Members">
<?php foreach ($ctx['members'] as $m): ?><li><?= face($m, 'large') ?> <div><strong><?= e($m['username']) ?></strong><span><?= e(DjevelLama\Controllers\Controller::ROLES[$m['role']]) ?></span></div></li>
<?php endforeach ?></ul>
<?php if ($now && ($now['date'] || $ctx['can_edit'])): $back = "/c/{$ctx['slug']}"; ?>
<section class="today"><h2>Current date</h2>
<?php if ($now['date']): ?><p><a href="<?= url("/c/{$ctx['slug']}/note/{$now['note']['uid']}") ?>"><?= e($now['calendar']->format($now['date'], true)) ?></a></p>
<?php foreach ($now['calendar']->moons($now['date']) as $m): ?><p class="quiet"><?= e($m['name']) ?>: <?= e(lcfirst($m['phase'])) ?></p><?php endforeach ?>
<?php if ($events): ?><ul class="on-day"><?php foreach ($events as $x): ?><li><a href="<?= url("/c/{$ctx['slug']}/note/{$x['note']['uid']}") ?>"><?= icon($x['note']['type'], true) ?> <?= e($x['note']['title']) ?></a></li><?php endforeach ?></ul><?php endif ?>
<?php if ($ctx['can_edit']) { $calendar = $now['calendar']; require __DIR__ . '/move_date.php'; } ?>
<?php else: ?><p>It no longer exists in <a href="<?= url("/c/{$ctx['slug']}/note/{$now['note']['uid']}") ?>"><?= e($now['note']['title']) ?></a>. Set it again there.</p><?php endif ?></section>
<?php endif ?>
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
