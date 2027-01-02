<?php use DjevelLama\Notes\Types; ?>
<div class="head"><h1><?= e($ctx['name']) ?></h1>
<?php if ($ctx['can_edit']): ?><a class="button" href="<?= url("/{$ctx['path']}/new") ?>">New note</a><?php endif ?></div>
<?php if ($ctx['summary']): ?><p class="lead"><?= nl2br(e($ctx['summary'])) ?></p><?php endif ?>
<?php if ($askTables): ?><form method="post" class="ask" action="<?= url("/{$ctx['path']}/tables") ?>"><?= csrf() ?>
  <h2>Random tables for <?= e($ctx['world_name']) ?></h2>
  <p>The randomizer makes NPCs and encounters from lists that belong to the world, such as ancestries, names and professions. Do you want to start with the ready-made lists, or change them now? You can always change them later.</p>
  <div class="row"><button name="answer" value="keep">Use the ready-made lists</button> <button name="answer" value="change" class="second">Look at the lists and change them</button></div>
</form><?php endif ?>
<?php if ($ctx['is_library']): ?><p>A rules library. Campaigns that use it can link to what is here, and their game masters choose what players can read.</p>
<?php elseif ($ctx['is_world']): ?><p>Everything here belongs to the world, so all its campaigns can use it. Players see nothing until it is revealed in their campaign, or to everyone.</p><?php endif ?>
<?php if ($ctx['is_world']): ?><?php if ($campaigns): ?><section><h2><?= $ctx['is_library'] ? 'Used in' : 'Your campaigns here' ?></h2><ul class="cards"><?php foreach ($campaigns as $x): ?><?= card($x, "/c/{$x['slug']}", DjevelLama\Controllers\Controller::ROLES[$x['role']], $x['summary']) ?><?php endforeach ?></ul></section><?php endif ?><?php endif ?>
<?php if ($ctx['wiki_on']): ?><p><a href="<?= url("/wiki/{$ctx['world_slug']}") ?>">Public wiki of <?= e($ctx['world_name']) ?></a></p>
<?php elseif ($ctx['can_edit'] && !$ctx['is_library']): ?><p class="quiet">The public wiki of <?= e($ctx['world_name']) ?> is off. <a href="<?= url("/wiki/{$ctx['world_slug']}") ?>">See how it would look</a></p><?php endif ?>
<?php if ($ctx['members']): ?><ul class="members" aria-label="Members">
<?php foreach ($ctx['members'] as $m): ?><li><?= face($m, 'large') ?> <div><strong><?= e($m['username']) ?></strong><span><?= e(DjevelLama\Controllers\Controller::ROLES[$m['role']]) ?></span></div></li>
<?php endforeach ?></ul><?php endif ?>
<?php if ($now && ($now['date'] || $ctx['can_edit'])): $back = "/{$ctx['path']}"; ?>
<section class="today"><h2>Current date</h2>
<?php if ($now['date']): ?><p><a href="<?= url("/{$ctx['path']}/note/{$now['note']['uid']}") ?>"><?= e($now['calendar']->format($now['date'], true)) ?></a></p>
<?php foreach ($now['calendar']->moons($now['date']) as $m): ?><p class="quiet"><?= e($m['name']) ?>: <?= e(lcfirst($m['phase'])) ?></p><?php endforeach ?>
<?php if ($events): ?><ul class="on-day"><?php foreach ($events as $x): ?><li><a href="<?= url("/{$ctx['path']}/note/{$x['note']['uid']}") ?>"><?= icon($x['note']['type'], true) ?> <?= e($x['note']['title']) ?></a></li><?php endforeach ?></ul><?php endif ?>
<?php if ($ctx['can_edit']) { $calendar = $now['calendar']; require __DIR__ . '/move_date.php'; } ?>
<?php else: ?><p>It no longer exists in <a href="<?= url("/{$ctx['path']}/note/{$now['note']['uid']}") ?>"><?= e($now['note']['title']) ?></a>. Set it again there.</p><?php endif ?></section>
<?php endif ?>
<?php if ($news && $news['items']): ?>
<section class="news"><h2>New since last time</h2>
<ul><?php foreach ($news['items'] as $x): ?><li><a href="<?= url($x['url']) ?>"><?= icon($x['icon']) ?> <?= e($x['title']) ?></a> <span><?= e($x['what']) ?></span></li><?php endforeach ?></ul>
<?php if ($news['more']): ?><p class="quiet">Only the first <?= count($news['items']) ?> are shown.</p><?php endif ?>
<form method="post" action="<?= url("/{$ctx['path']}/news") ?>"><?= csrf() ?><input type="hidden" name="until" value="<?= $news['until'] ?>"><button class="second">Mark all as read</button></form></section>
<?php endif ?>
<?php if (!$recent): ?>
<p><?= $ctx['is_library'] ? 'This library is empty. Write its first entry, such as a spell or an opponent.' : ($ctx['can_edit'] ? ($ctx['is_world'] ? 'This world' : 'This campaign') . ' has no notes yet. A good first note is the place where the story starts.' : 'Nothing has been revealed yet. Notes appear here as your game master reveals them.') ?></p>
<?php if ($ctx['can_edit']): ?><p><a href="<?= url("/{$ctx['path']}/new?type=" . ($ctx['is_library'] ? 'ability' : 'location')) ?>"><?= $ctx['is_library'] ? 'Create a spell or ability' : 'Create a location' ?></a></p><?php endif ?>
<?php else: ?>
<h2>Recently changed</h2>
<ul class="notes">
<?php foreach ($recent as $n): ?><li><a href="<?= url("/{$ctx['path']}/note/{$n['uid']}") ?>"><?= icon($n['type']) ?> <?= e($n['title']) ?></a> <span><?= e(ucfirst(Types::singular($n['type']))) ?></span></li><?php endforeach ?>
</ul>
<h2>All notes</h2>
<ul class="counts">
<?php foreach ($counts as $t => $count): if ($count): ?><li><a href="<?= url("/{$ctx['path']}/type/$t") ?>"><?= e(Types::plural($t)) ?></a> <?= $count ?></li><?php endif; endforeach ?>
</ul>
<?php endif ?>
