<?php use DjevelLama\WorldTrash; $word = $ctx['is_library'] ? 'library' : 'world'; $n = fn (int $c, string $one, string $many): string => $c === 1 ? "one $one" : "$c $many"; ?>
<div class="narrow">
<h1>Delete this <?= $word ?></h1>
<p><strong><?= e($ctx['name']) ?></strong> disappears for everyone at once, with <?= $n($notes, $ctx['is_library'] ? 'entry' : 'note', $ctx['is_library'] ? 'entries' : 'notes') ?> and <?= $n($pictures, 'picture', 'pictures') ?><?= !$ctx['is_library'] && $ctx['wiki_on'] ? ', and its public wiki' : '' ?>.</p>
<?php if ($campaigns && !$ctx['is_library']): ?>
<p>These campaigns disappear with it, with their journals, comments and messages:</p>
<ul><?php foreach ($campaigns as $c): ?><li><?= e($c['name']) ?>, <?= $n((int) $c['people'], 'person', 'people') ?><?= $c['gms'] === null ? '' : ', run by ' . e($c['gms']) ?></li><?php endforeach ?></ul>
<?php elseif ($campaigns): ?>
<p><?= $n(count($campaigns), 'campaign uses it, and loses', 'campaigns use it, and lose') ?> what is in it. What they have revealed comes back if you restore the library.</p>
<?php endif ?>
<p>You can restore it for <?= WorldTrash::DAYS ?> days. After that it is gone for good. To keep a copy, <a href="<?= url("/{$ctx['path']}/export") ?>">export it</a> first.</p>
<form method="post" class="stack danger" action="<?= url("/{$ctx['path']}/delete") ?>"><?= csrf() ?>
  <?php if ($error !== ''): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
  <label>Write the name of the <?= $word ?> to confirm <input name="name" autocomplete="off" required><small><?= e($ctx['name']) ?></small></label>
  <button>Delete <?= $word ?></button>
</form>
<p><a href="<?= url("/{$ctx['path']}/settings") ?>">Back to settings</a></p>
</div>
