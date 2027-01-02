<?php $at = "/{$ctx['path']}/tables"; ?>
<nav class="path" aria-label="Path"><ol><li><a href="<?= url($at) ?>">Randomizer</a></li></ol></nav>
<h1>Ancestries and names</h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<p class="lead">An NPC gets an ancestry first, and then a name from its lists.</p>
<p>The ready-made ones follow the main game system of <?= e($ctx['world_name']) ?>. When you save changes here, the world keeps your list instead.</p>
<form method="post" class="stack ancestries" action="<?= url("$at/ancestries") ?>"><?= csrf() ?>
  <input type="hidden" name="hash" value="<?= e($about['hash']) ?>">
  <?php foreach ($rows as $i => $r): $new = implode('', array_diff_key($r, ['weight' => 1])) === ''; ?>
  <details<?= $error !== '' && !$new ? ' open' : '' ?>><summary><?= $new ? 'Add another' : e($r['name'] ?: 'Without a name') ?></summary><div class="stack">
    <div class="row"><label class="grow">Ancestry <input name="a[<?= $i ?>][name]" value="<?= e($r['name']) ?>" maxlength="60"></label>
    <label>How common <input type="number" name="a[<?= $i ?>][weight]" value="<?= e($r['weight']) ?>" min="1" max="9999"></label></div>
    <?php foreach (['female' => 'Female names', 'male' => 'Male names', 'any' => 'Names for anyone', 'family' => 'Family names'] as $k => $label): ?>
    <label><?= $label ?> <textarea name="a[<?= $i ?>][<?= $k ?>]" rows="<?= $r[$k] === '' ? 2 : 3 ?>"><?= "\n" . e($r[$k]) ?></textarea></label>
    <?php endforeach ?>
    <small>Separate names with commas.<?= $new ? '' : ' Empty the name of the ancestry to remove it.' ?></small></div></details>
  <?php endforeach ?>
  <p><small>An ancestry with 4 as how common it is comes up four times as often as one with 1.</small></p>
  <div class="row"><button>Save ancestries</button><?php if ($about['changed']): ?> <button name="action" value="reset" class="second">Use the ready-made ancestries</button><?php endif ?> <a href="<?= url($at) ?>">Cancel</a></div>
</form>
