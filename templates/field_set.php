<?php use DjevelLama\Notes\Types; $at = "/{$ctx['path']}/fields"; ?>
<nav class="path" aria-label="Path"><ol><li><a href="<?= url($at) ?>">Fields</a></li></ol></nav>
<h1><?= e($set['name']) ?></h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if ($set['error']): ?><p class="error">The file <code>.fields/<?= e($id) ?>.yaml</code> in the world's folder cannot be read, so notes show none of these fields to players. <?= e($set['error']) ?></p><?php endif ?>
<p>Choose a type of note to change its fields.</p>
<ul class="field-types"><?php foreach (Types::ALL as $k => $t): $groups = $set['types'][$k] ?? []; ?><li><a href="<?= url("$at/$id/$k") ?>"><?= icon($k) ?> <?= e($t[0]) ?></a>
  <?php if ($groups): ?><dl><?php foreach ($groups as $g): ?><div><dt><?= e($g['name']) ?>, <?= $g['open'] ? 'open' : 'hidden' ?></dt><dd><?= e(implode(', ', $g['fields'])) ?></dd></div><?php endforeach ?></dl><?php else: ?><span class="quiet">No fields</span><?php endif ?></li><?php endforeach ?></ul>
<?php if ($fields = \DjevelLama\Notes\Fields::fieldsOf($set, 'opponent')): ?><form method="post" class="totals" action="<?= url("$at/$id") ?>"><?= csrf() ?><input type="hidden" name="hash" value="<?= e($set['hash']) ?>">
  <h2>Totals in encounters</h2>
  <p>Encounters add these up for all their opponents. Choose fields that hold a number for one opponent, such as health.</p>
  <fieldset class="tag-picks"><legend class="unseen">Fields to add up</legend><?php foreach ($fields as $f): ?><label><input type="checkbox" name="total[]" value="<?= e($f) ?>"<?= in_array($f, $set['totals'], true) ? ' checked' : '' ?>> <?= e($f) ?></label><?php endforeach ?></fieldset>
  <button name="action" value="totals">Save totals</button>
</form><?php endif ?>
<?php if ($set['own']): ?><div class="narrow">
<form method="post" class="stack" action="<?= url("$at/$id") ?>"><?= csrf() ?><input type="hidden" name="hash" value="<?= e($set['hash']) ?>">
  <h2>Name</h2>
  <label>Name of the set <input name="name" value="<?= e($set['name']) ?>" maxlength="60" required></label>
  <button>Rename set</button>
</form>
<details class="danger"><summary>Delete this set</summary><form method="post" action="<?= url("$at/$id") ?>"><?= csrf() ?>
<p>What you have written in its fields stays in the notes, but only game masters see it. A set that is in use cannot be deleted.</p>
<button name="action" value="delete">Delete set</button></form></details>
</div><?php endif ?>
