<h1>Search</h1>
<?php if (trim($q) === ''): ?><p>Type a word in the search field above.</p>
<?php elseif (!$results && !$journal): ?><p>No notes contain “<?= e($q) ?>”.</p>
<?php else: ?>
<ul class="results">
<?php foreach ($results as $n): ?><li><a href="<?= url(note_path($ctx, $n)) ?>"><?= icon($n['type'], true) ?> <?= e($n['title']) ?></a><?php if (isset($n['library'])): ?> <small class="quiet"><?= e($n['library']) ?></small><?php endif ?><p><?= e($n['excerpt']) ?></p></li><?php endforeach ?>
</ul>
<?php if ($journal): ?><h2>In the journal</h2><ul class="results"><?php foreach ($journal as $x): ?><li><a href="<?= url("/{$ctx['path']}/journal/{$x['uid']}") ?>"><?= icon('journal') ?> <?= e($x['title']) ?></a> <small class="quiet"><?= e($x['username']) ?></small></li><?php endforeach ?></ul><?php endif ?>
<?php endif ?>
