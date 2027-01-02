<h1>Export what is yours</h1>
<p>You get a ZIP file with plain Markdown, which you can read in any text editor or in programs such as Obsidian. Nobody else is told about it.</p>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<?php $box = function (string $k, array $p) use ($chosen): void { ?><label class="check"><input type="checkbox" name="parts[]" value="<?= $k ?>"<?= ($chosen === null ? $p[2] : in_array($k, $chosen, true)) ? ' checked' : '' ?>> <span><?= e($p[0]) ?><?php if ($p[1]): ?> <small><?= e($p[1]) ?></small><?php endif ?></span></label><?php }; ?>
<form method="post" class="stack export" action="<?= url("/{$ctx['path']}/export/mine") ?>"><?= csrf() ?>
  <fieldset><legend>What you wrote</legend><?php foreach ($written as $k => $p) { $box($k, $p); } ?></fieldset>
  <?php if ($more = array_diff_key($parts, $written)): ?><fieldset><legend>What you know from the campaign</legend><?php foreach ($more as $k => $p) { $box($k, $p); } ?>
    <?php foreach ($libraries as $l): ?><label class="check"><input type="checkbox" name="libraries[]" value="<?= e($l['world_slug']) ?>"> <span>What you can read in the rules library <?= e($l['name']) ?></span></label><?php endforeach ?>
    <small>The file can hold things only you know, so think twice before you share it with the others.</small></fieldset><?php endif ?>
  <?php if ($ctx['can_edit']): ?><p>The rest of the campaign has <a href="<?= url("/{$ctx['path']}/export") ?>">its own export</a>.</p><?php endif ?>
  <button>Download</button>
</form>
