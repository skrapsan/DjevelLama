<?php $at = "/{$ctx['path']}/tables"; ?>
<nav class="path" aria-label="Path"><ol><li><a href="<?= url($at) ?>">Randomizer</a></li></ol></nav>
<div class="head"><h1><?= e($table['name']) ?></h1><a class="button second" href="<?= url("$at/edit/$id") ?>">Change table</a></div>
<?php if ($table['error']): ?><p class="error" role="alert">The file for this table cannot be read. <?= e($table['error']) ?></p><?php endif ?>
<div class="prose"><?php if ($times === 1): ?><p class="rolled"><?= $results[0] ?></p><?php else: ?><ol class="rolled"><?php foreach ($results as $r): ?><li><?= $r ?></li><?php endforeach ?></ol><?php endif ?></div>
<form class="row roll-again" action="<?= url("$at/roll/$id") ?>"><button><?= icon('dice') ?> Roll again</button><label>Times <input type="number" name="times" value="<?= $times ?>" min="1" max="20"></label></form>
