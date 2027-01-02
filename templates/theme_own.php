<?php /** The themes made for a world, for those who can change them. */ $mine = $this->themes->all($ctx); ?>
<section id="own-themes"><h2>Make a theme</h2>
  <p>Choose your own colours, fonts and background picture. A theme belongs to <?= e($ctx['world_name']) ?>, and all its campaigns can use it.</p>
  <?php if ($mine): ?><ul class="notes"><?php foreach ($mine as $id => $t): ?><li><a href="<?= url("/{$ctx['path']}/theme/edit/$id") ?>"><?= e($t['name']) ?></a></li><?php endforeach ?></ul><?php endif ?>
  <p><a class="button second" href="<?= url("/{$ctx['path']}/theme/new") ?>">New theme</a></p></section>
