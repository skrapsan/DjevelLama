<?php use DjevelLama\Notes\Types; $at = "/{$ctx['path']}/fields"; ?>
<nav class="path" aria-label="Path"><ol><li><a href="<?= url($at) ?>">Fields</a></li><li><a href="<?= url("$at/$id") ?>"><?= e($set['name']) ?></a></li></ol></nav>
<h1>Fields for <?= e(lcfirst(Types::plural($of))) ?></h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<p class="lead">An open group is seen by everyone who can see the note. A hidden group is shown to nobody until you reveal it in each note.</p>
<p>A change counts at once, also in notes that players can already see. If you open a group, or move a field to an open group, they see what is in it. A group with a new name is hidden again. What you have written in a field you rename or remove stays in the note, but only game masters see it.</p>
<form method="post" class="stack field-groups" action="<?= url("$at/$id/$of") ?>"><?= csrf() ?>
  <input type="hidden" name="hash" value="<?= e($hash) ?>">
  <?php foreach ($groups as $i => $g): $new = $g['name'] . $g['fields'] === ''; ?>
  <fieldset><legend><?= $new ? 'Another group' : e($g['name']) ?></legend>
    <label>Name of the group <input name="group[<?= $i ?>][name]" value="<?= e($g['name']) ?>" maxlength="60"></label>
    <div class="openness"><label class="check"><input type="radio" name="group[<?= $i ?>][open]" value="0"<?= $g['open'] ? '' : ' checked' ?>> Hidden until revealed</label>
    <label class="check"><input type="radio" name="group[<?= $i ?>][open]" value="1"<?= $g['open'] ? ' checked' : '' ?>> Open with the note</label></div>
    <label>Fields <textarea name="group[<?= $i ?>][fields]" rows="<?= max(3, substr_count($g['fields'], "\n") + 2) ?>"><?= "\n" . e($g['fields']) ?></textarea><small>One on each line.<?= $new ? '' : ' Empty the box to remove the group.' ?></small></label>
  </fieldset>
  <?php endforeach ?>
  <div class="row"><button>Save fields</button><?php if (!$set['own'] && in_array($of, $set['changed'], true)): ?> <button name="action" value="reset" class="second">Use the ready-made fields</button><?php endif ?> <a href="<?= url("$at/$id") ?>">Cancel</a></div>
</form>
