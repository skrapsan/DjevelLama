<h1><?= $id === '' ? 'New pin' : 'Change pin' ?></h1>
<p><a href="<?= url("/c/{$ctx['slug']}/note/{$note['uid']}") ?>">Back to <?= e($note['title']) ?></a></p>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" class="stack narrow" action="<?= url("/c/{$ctx['slug']}/note/{$note['uid']}/pin" . ($id === '' ? '' : "/$id")) ?>">
<?php require __DIR__ . '/pin_fields.php' ?>
  <div class="row"><button><?= $id === '' ? 'Add pin' : 'Save pin' ?></button>
  <?php if ($id !== ''): ?><button class="second" formnovalidate formaction="<?= url("/c/{$ctx['slug']}/note/{$note['uid']}/pin/$id/delete") ?>">Remove pin</button><?php endif ?></div>
</form>
