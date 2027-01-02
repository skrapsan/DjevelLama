<?php $at = "/{$ctx['path']}/tables"; $own = array_filter($tables, fn ($t) => $t['own']);
$row = function (string $id, array $t) use ($at): void { $n = count($t['entries']); ?>
<li><a href="<?= url("$at/edit/$id") ?>"><?= e($t['name']) ?></a> <small><?= $t['error'] ? '<span class="error">Cannot be read</span>' : ($n === 1 ? 'One line' : "$n lines") . ($t['changed'] ? ', changed' : '') ?></small></li>
<?php }; ?>
<h1>Randomizer</h1>
<ul class="tools">
  <li><a href="<?= url("$at/npc") ?>"><?= icon('opponent') ?> <strong>Random NPC</strong></a><p>Someone with a name, a manner, a past and something they want.</p></li>
  <li><a href="<?= url("$at/encounter") ?>"><?= icon('encounter') ?> <strong>Random encounter</strong></a><p>A goal, the terrain, and monsters picked from your opponents.</p></li>
</ul>
<section><div class="head"><h2>Your own tables</h2><a class="button second" href="<?= url("$at/new") ?>">New table</a></div>
<?php if (!$own): ?><p>Make a table for anything you want to leave to chance, such as weather, rumours or what is in a pocket.</p>
<?php else: ?><ul class="notes"><?php foreach ($own as $id => $t): ?><li><a href="<?= url("$at/roll/$id") ?>"><?= e($t['name']) ?></a> <span><?= $t['error'] ? '<span class="error">Cannot be read</span>' : '' ?> <a class="small" href="<?= url("$at/edit/$id") ?>">Change<span class="unseen"> <?= e($t['name']) ?></span></a></span></li><?php endforeach ?></ul><?php endif ?></section>
<section id="lists"><h2>Lists behind the tools</h2>
<p>All campaigns in <?= e($ctx['world_name']) ?> share these lists, and your own tables.</p>
<div class="columns"><div><h3>For NPCs</h3><ul class="notes">
<li><a href="<?= url("$at/ancestries") ?>">Ancestries and names</a> <small><?= $ancestries['error'] ? '<span class="error">Cannot be read</span>' : count($ancestries['list']) . ($ancestries['changed'] ? ', changed' : '') ?></small></li>
<?php foreach ($tables as $id => $t) { if ($t['tool'] === 'npc') { $row((string) $id, $t); } } ?></ul></div>
<div><h3>For encounters</h3><ul class="notes"><?php foreach ($tables as $id => $t) { if ($t['tool'] === 'encounter') { $row((string) $id, $t); } } ?></ul></div></div></section>
