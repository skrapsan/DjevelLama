<?php $at = "/{$ctx['path']}/tables"; $ready = array_filter($this->tables->all($ctx), fn ($t) => !$t['own']); ?>
<nav class="path" aria-label="Path"><ol><li><a href="<?= url($at) ?>">Randomizer</a></li></ol></nav>
<div class="narrow wide-form">
<h1><?= $id === '' ? 'New table' : e($table['name']) ?></h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" class="stack" action="<?= url($id === '' ? "$at/new" : "$at/edit/$id") ?>"><?= csrf() ?>
  <input type="hidden" name="hash" value="<?= e($table['hash']) ?>">
  <?php if ($table['own']): ?><label>Name <input name="name" value="<?= e($table['name']) ?>" maxlength="60" required></label><?php endif ?>
  <label>Lines <textarea name="lines" rows="<?= min(24, max(8, substr_count($table['lines'], "\n") + 3)) ?>" required><?= "\n" . e($table['lines']) ?></textarea><small>One result on each line. All are equally likely, unless a line ends with a star and a number: <code>Low *6</code> comes up six times as often as a line without one.</small></label>
  <?php if ($id === 'mix'): ?><div><h2>How to write a mix</h2><p>Write a name, an equals sign, and how many there are of each kind. <code>players</code> stands for the number of players, and you can do sums with it: <code>Elite and guards = 1 elite, players-2 standard</code>. The kinds are solo, elite, standard and minion (or mook). Halves are rounded up.</p></div><?php endif ?>
  <div class="row"><button>Save</button><?php if ($table['changed']): ?> <button name="action" value="delete" class="second" formnovalidate>Use the ready-made list</button><?php endif ?> <a href="<?= url($at) ?>">Cancel</a></div>
</form>
<details class="more"<?= $id === '' ? ' open' : '' ?>><summary>Dice, names and other tables in a line</summary>
<dl class="tokens">
  <div><dt><code>{2d6+1}</code></dt><dd>rolls dice</dd></div>
  <div><dt><code>{3-12}</code></dt><dd>a number from 3 to 12</dd></div>
  <div><dt><code>{Profession}</code></dt><dd>rolls on the table with that name, also your own. The ready-made ones are <?= e(implode(', ', array_column(array_diff_key($ready, ['mix' => 1]), 'name'))) ?> and Ancestry.</dd></div>
  <div><dt><code>{Name}</code></dt><dd>a name, or <code>{Name: Elf}</code> for one from that ancestry</dd></div>
  <div><dt><code>{player}</code></dt><dd>one of the players in the campaign</dd></div>
  <div><dt><code>[[Note title]]</code></dt><dd>a link to a note</dd></div>
</dl></details>
<?php if ($id !== '' && $table['own']): ?><details class="danger"><summary>Delete this table</summary><form method="post" action="<?= url("$at/edit/$id") ?>"><?= csrf() ?><input type="hidden" name="hash" value="<?= e($table['hash']) ?>">
<p>All campaigns in <?= e($ctx['world_name']) ?> lose it. Other tables that roll on it show its name instead.</p><button name="action" value="delete">Delete table</button></form></details><?php endif ?>
</div>
