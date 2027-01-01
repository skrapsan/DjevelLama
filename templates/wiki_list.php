<h1>Public worlds</h1>
<?php if ($wikis): ?><p>Anyone can read about these worlds. No account is needed.</p>
<ul class="cards"><?php foreach ($wikis as $w): ?><?= card($w, "/wiki/{$w['slug']}", pages((int) $w['notes'])) ?><?php endforeach ?></ul>
<?php else: ?><p>No worlds here are public yet.</p><?php endif ?>
