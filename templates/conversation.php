<?php if ($with): ?><nav class="path" aria-label="Path"><ol><li><a href="<?= url("/{$ctx['path']}/messages") ?>">Messages</a></li></ol></nav><?php endif ?>
<h1><?= $with ? e($with['username']) : 'Messages to your game masters' ?></h1>
<section class="talk">
<?php if ($items): $mayEdit = false; ?><ol><?php require __DIR__ . '/talk.php' ?></ol><?php else: ?><p><?= $with ? 'Nothing has been written yet. Only ' . e($with['username']) . ' and the game masters can read this conversation.' : 'Write about secret plans, or ask what you would rather not ask in front of the others. Only you and the game masters can read this.' ?></p><?php endif ?>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" class="stack" action="<?= url("/{$ctx['path']}/messages" . ($with ? "/{$with['id']}" : '')) ?>"><?= csrf() ?>
  <label>Message <textarea name="body" rows="4" maxlength="5000" required><?= "\n" . e($text) ?></textarea></label>
  <small>Read by <?= $with ? e($with['username']) : 'you' ?> and <?= e(implode(', ', array_column(array_filter($ctx['members'], fn ($m) => in_array($m['role'], ['gm', 'cogm'], true)), 'username'))) ?>. You can link with [[Note title]]. A backup of the whole site, which administrators can download, holds messages too.</small>
  <button>Send</button></form></section>
