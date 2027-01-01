<?php // The rules libraries of a campaign, for its game master.
use DjevelLama\Notes\Types;
$at = "/{$ctx['path']}/rules";
$about = fn (array $l): string => implode(', ', array_filter([$systems[$l['game_system'] ?? '']['name'] ?? '', match ($n = array_sum($counts[$l['world_id']])) { 0 => 'empty', 1 => 'one entry', default => "$n entries" }])); ?>
<h1>Rules libraries</h1>
<p class="lead">Spells, items, opponents and other rules that several campaigns can use, whatever world they are in. Links in your notes look in the campaign first, then in <?= e($ctx['world_name']) ?>, and then here.</p>
<?php foreach ($ctx['libraries'] as $l): $types = array_keys($counts[$l['world_id']] + array_flip($l['open_types'])); ?>
<form method="post" class="stack narrow library" action="<?= url($at) ?>"><?= csrf() ?><input type="hidden" name="library" value="<?= (int) $l['world_id'] ?>">
  <h2><a href="<?= url("/{$l['path']}") ?>"><?= e($l['name']) ?></a></h2>
  <p class="quiet"><?= e(ucfirst($about($l))) ?></p>
  <?php if ($types): ?><fieldset><legend>What can players read at once?</legend>
  <?php foreach (array_intersect(array_keys(Types::ALL), $types) as $t): ?><label class="check"><input type="checkbox" name="open[]" value="<?= $t ?>"<?= in_array($t, $l['open_types'], true) ? ' checked' : '' ?>> <?= icon($t) ?> <?= e(Types::plural($t)) ?> <span class="quiet"><?= $counts[$l['world_id']][$t] ?? 0 ?></span></label><?php endforeach ?>
  <small>The rest is hidden until you reveal it, one entry at a time. Secrets and hidden fields stay hidden also in entries that are open.</small></fieldset><?php endif ?>
  <div class="row"><?php if ($types): ?><button name="action" value="save">Save</button><?php endif ?> <button name="action" value="remove" class="second">Stop using it</button></div>
</form>
<?php endforeach ?>
<section class="narrow"><h2>Add a library</h2>
<?php if ($more): ?><ul class="notes"><?php foreach ($more as $l): ?><li><div><strong><?= e($l['name']) ?></strong> <small class="quiet"><?= e(ucfirst($about($l))) ?><?= $l['edits'] ? '' : ', shared by ' . e($l['owner']) ?></small></div>
  <form method="post" action="<?= url($at) ?>"><?= csrf() ?><input type="hidden" name="library" value="<?= (int) $l['world_id'] ?>"><button name="action" value="add" class="second">Use<span class="unseen"> <?= e($l['name']) ?></span></button></form></li><?php endforeach ?></ul>
<?php else: ?><p>There are no <?= $ctx['libraries'] ? 'more ' : '' ?>libraries you can use. You can use those you own or edit, and those their owners share with every game master here.</p><?php endif ?>
<p><a href="<?= url('/libraries/new') ?>">Make a new library</a></p></section>
