<?php /** Worlds with a public wiki. */ if ($wikis): ?>
<section class="public-worlds"><h2><a href="<?= url('/wiki') ?>">Public worlds</a></h2>
<ul class="cards"><?php foreach ($wikis as $w): ?><?= card($w, "/wiki/{$w['slug']}", pages((int) $w['notes'])) ?><?php endforeach ?></ul></section>
<?php endif ?>
