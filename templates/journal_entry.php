<?php use DjevelLama\Notes\Journal; $at = "/{$ctx['path']}/journal"; ?>
<article class="note journal-entry">
  <nav class="path" aria-label="Path"><ol><li><a href="<?= url($at) ?>">Journal</a></li></ol></nav>
  <header class="head"><div><h1><?= e($entry['title']) ?></h1><p class="quiet"><?= face($entry) ?> <?= e($entry['username']) ?>, <?= when($entry['created_at']) ?></p></div>
  <?php if ($mine): ?><a class="button" href="<?= url("$at/{$entry['uid']}/edit") ?>">Edit</a><?php endif ?></header>
  <div class="prose"><?= $body ?></div>
  <?php if ($mine || $entry['readers'] === 'gm'): ?><aside><section><h2>Who can read it</h2><p><?= $mine ? e(Journal::READERS[$entry['readers']]) : e($entry['username']) . ' and the game masters' ?></p></section></aside><?php endif ?>
</article>
