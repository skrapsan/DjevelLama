<h1>Search</h1>
<?php if (trim($q) === ''): ?><p>Type a word in the search field above.</p>
<?php elseif (!$results): ?><p>No pages contain “<?= e($q) ?>”.</p>
<?php else: ?>
<ul class="results">
<?php foreach ($results as $n): ?><li><a href="<?= $href($n) ?>"><?= icon($n['type'], true) ?> <?= e($n['title']) ?></a><p><?php if (isset($n['section'])): ?>In <?= e($n['section']['name']) ?>. <?php endif ?><?= e($n['excerpt']) ?></p></li><?php endforeach ?>
</ul>
<?php endif ?>
