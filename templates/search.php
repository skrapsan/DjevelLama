<h1>Search</h1>
<?php if (trim($q) === ''): ?><p>Type a word in the search field above.</p>
<?php elseif (!$results): ?><p>No notes contain “<?= e($q) ?>”.</p>
<?php else: ?>
<ul class="results">
<?php foreach ($results as $n): ?><li><a href="<?= url("/c/{$ctx['slug']}/note/{$n['uid']}") ?>"><?= icon($n['type'], true) ?> <?= e($n['title']) ?></a><p><?= e($n['excerpt']) ?></p></li><?php endforeach ?>
</ul>
<?php endif ?>
