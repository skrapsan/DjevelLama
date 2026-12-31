<?php use DjevelLama\Notes\Types; ?>
<h1><?= e($wiki['name']) ?></h1>
<?php if ($wiki['id']): ?><p>A campaign in <a href="<?= url("/{$wiki['main_path']}") ?>"><?= e($wiki['world_name']) ?></a></p><?php endif ?>
<?php if (!$byType && !$wiki['sections']): ?><p>Nothing here is public yet.</p><?php endif ?>
<?php foreach ($byType as $type => $notes): ?>
<section><h2><?= e(Types::plural($type)) ?></h2>
<ul class="notes"><?php foreach ($notes as $n): ?><li><a href="<?= $href($n) ?>"><?= icon($type) ?> <?= e($n['title']) ?></a></li><?php endforeach ?></ul></section>
<?php endforeach ?>
<?php if (!$wiki['id'] && $wiki['sections']): ?>
<section><h2>Campaigns</h2>
<ul class="cards"><?php foreach ($wiki['sections'] as $s): ?><?= card($s, "/{$wiki['main_path']}/c/{$s['slug']}", "A campaign in {$wiki['world_name']}") ?><?php endforeach ?></ul></section>
<?php endif ?>
