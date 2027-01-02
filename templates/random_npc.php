<?php use DjevelLama\Tables\Defaults; $at = "/{$ctx['path']}/tables";
// Grouped as in the note, where each part after the first can be revealed on its own.
$groups = ['At first sight' => ['name', 'ancestry', 'gender', 'age', 'profession', 'physical'], 'Manner' => ['attitude', 'personality', 'interest', 'patience'],
    'Background' => ['background', 'relationship'], 'What they want' => ['motivation', 'goal'], 'For the game master' => ['alignment', 'challenge', 'romance']]; ?>
<nav class="path" aria-label="Path"><ol><li><a href="<?= url($at) ?>">Randomizer</a></li></ol></nav>
<h1>Random NPC</h1>
<form method="post" class="random" action="<?= url("$at/npc") ?>" data-random><?= csrf() ?>
  <button name="roll" value="none" class="unseen" tabindex="-1" aria-hidden="true">Keep</button>
  <?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
  <div class="row random-bar"><button name="roll" value="all"><?= icon('dice') ?> Roll a new NPC</button> <button name="action" value="save" class="second">Save as a note</button>
  <?php if ($campaigns): ?><label>Knows players in <select name="with"><option value="">No campaign</option><?php foreach ($campaigns as $x): ?><option value="<?= e($x['slug']) ?>"<?= $x['slug'] === $with ? ' selected' : '' ?>><?= e($x['name']) ?></option><?php endforeach ?></select></label><?php endif ?></div>
  <?php foreach ($groups as $title => $ids): ?><fieldset><legend><?= $title ?></legend><div class="rolls">
    <?php foreach ($ids as $id): $label = Defaults::label($id); $long = $tables[$id]['long'] ?? false; ?><div class="<?= $long ? 'long' : '' ?>"><label for="r-<?= $id ?>"><?= $label ?></label>
      <input id="r-<?= $id ?>" name="<?= $id ?>" value="<?= e($npc[$id]) ?>" maxlength="1000" autocomplete="off">
      <button class="again" name="roll" value="<?= $id ?>" title="Roll again" aria-label="Roll <?= e(lcfirst($label)) ?> again"><?= icon('dice') ?></button></div>
    <?php endforeach ?></div></fieldset>
  <?php endforeach ?>
  <p class="quiet">You can write over anything. A new ancestry or gender also gives a new name. In the note, each part after the first is a secret of its own, and <?= $ctx['is_world'] ? 'the note belongs to the world' : 'the note belongs to this campaign only' ?>.</p>
</form>
