<?php use DjevelLama\Notes\Fight;
$num = fn (int|float|null $x): string => $x === null ? '' : (string) $x;
$on = $fight->round > 0; $last = count($fight->rows) - 1; ?>
<h1>Initiative</h1>
<?php if ($fight->from['uid'] !== ''): ?><p><?php if (isset($urls[$fight->from['uid']])): ?><a href="<?= url($urls[$fight->from['uid']]) ?>"><?= icon('encounter') ?> <?= e($fight->from['title']) ?></a><?php else: ?><?= e($fight->from['title']) ?><?php endif ?></p><?php endif ?>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" class="fight" action="<?= url("/{$ctx['path']}/fight/change") ?>" autocomplete="off"><?= csrf() ?><input type="hidden" name="version" value="<?= $version ?>">
  <button class="unseen" name="action" value="save" tabindex="-1" aria-hidden="true">Save</button>
  <div class="fight-bar"><?php if ($on): ?>
    <strong>Round <?= $fight->round ?></strong> <button name="action" value="next">Next turn</button> <button class="second" name="action" value="previous">Previous turn</button>
    <?php else: ?><button name="action" value="begin">Begin round 1</button> <button class="second" name="action" value="roll">Roll for opponents</button><?php endif ?>
    <button class="second" name="action" value="save">Save</button></div>
  <?php if (!$on): ?><p>Write the initiative of each one, and then begin. Players see nothing yet. <strong>Roll for opponents</strong> rolls a d20 for each kind without a number and adds their own initiative bonus, if their fields have one. If your game does not use numbers, arrange them with the arrows instead.</p><?php endif ?>
  <?php if (!$fight->rows): ?><p class="quiet">Nobody is in the fight. Add someone below.</p><?php endif ?>
  <ol class="fighters"><?php foreach ($fight->rows as $i => $r): $x = $typed[$r['id']] ?? null; $x = is_array($x) ? array_filter($x, 'is_string') : null; $at = "row[{$r['id']}]"; $now = $r['id'] === $fight->turn; $who = e($r['name']);
    $out = $x ? isset($x['out']) : $r['out']; $see = $x['see'] ?? $r['see']; ?>
    <li<?= $now ? ' id="now" aria-current="true"' : '' ?> class="<?= $out ? 'is-out' : '' ?><?= $r['health'] === 0 ? ' is-down' : '' ?>">
      <label class="f-init">Initiative <input name="<?= $at ?>[init]" value="<?= e($x['init'] ?? $num($r['init'])) ?>" inputmode="decimal" maxlength="8"></label>
      <div class="f-name"><label>Name <input name="<?= $at ?>[name]" value="<?= e($x['name'] ?? $r['name']) ?>" maxlength="150"></label><?php if (isset($urls[$r['uid']])): ?><a href="<?= url($urls[$r['uid']]) ?>" target="_blank">Open<span class="unseen"> the note of <?= $who ?> in a new tab</span></a><?php endif ?></div>
      <label class="f-health">Health<?= $r['max'] !== null ? ' of ' . $num($r['max']) : '' ?> <input name="<?= $at ?>[health]" value="<?= e($x['health'] ?? $num($r['health'])) ?>" maxlength="7"></label>
      <label class="f-conditions">Conditions <input name="<?= $at ?>[conditions]" value="<?= e($x['conditions'] ?? $r['conditions']) ?>" maxlength="200"></label>
      <label class="f-see">Players see <select name="<?= $at ?>[see]"><?php foreach (Fight::SEE as $k => $t): ?><option value="<?= $k ?>"<?= $k === $see ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach ?></select></label>
      <label class="check f-out"><input type="checkbox" name="<?= $at ?>[out]" value="1"<?= $out ? ' checked' : '' ?>> Out</label>
      <span class="f-move"><button class="second" name="action" value="up:<?= $r['id'] ?>"<?= $i ? '' : ' disabled' ?> aria-label="Move <?= $who ?> up">&uarr;</button><button class="second" name="action" value="down:<?= $r['id'] ?>"<?= $i < $last ? '' : ' disabled' ?> aria-label="Move <?= $who ?> down">&darr;</button></span>
    </li><?php endforeach ?></ol>
  <small>In health, write <code>-7</code> to take away 7 or <code>+5</code> to add 5. Someone who is <strong>Out</strong> gets no more turns and is left out of the players' list. Empty a name to remove it. An opponent is “Unknown” to players until you reveal its note.</small>
  <div class="fight-bar is-low"><button class="second" name="action" value="save">Save</button> <button class="second" name="action" value="sort">Sort by initiative</button><?php if ($on): ?> <button class="second" name="action" value="roll">Roll for opponents without a number</button><?php endif ?></div>
  <fieldset class="foe-rows" data-names="<?= url("/{$ctx['path']}/names") ?>"><legend>Add to the fight</legend>
    <div class="foe-row"><label>Count <input type="number" name="add_count" min="1" max="100" placeholder="1"></label> <label>Name <input name="add" maxlength="150" list="foes"></label></div><datalist id="foes"></datalist>
    <div><button class="second" name="action" value="save">Add</button></div><small>Write the title of a note to bring its health along, or any other name. New ones go last.</small></fieldset>
</form>
<details class="danger"><summary>End the fight</summary><form method="post" action="<?= url("/{$ctx['path']}/fight/change") ?>"><?= csrf() ?>
<p>This removes the turn order, with health and conditions. Your notes are not changed.</p><button name="action" value="end">End the fight</button></form></details>
