<?php if ($wikis): ?>
<section><h2>Public wikis</h2>
<ul class="wikis"><?php foreach ($wikis as $w): ?><li><a href="<?= url("/wiki/{$w['slug']}") ?>"><?= e($w['name']) ?></a></li><?php endforeach ?></ul></section>
<?php endif ?>
