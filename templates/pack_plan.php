<?php $status = ['new' => '', 'same' => 'Already here', 'differs' => 'Differs from what is here']; $kind = ''; $any = array_any($plan['items'], fn ($i) => $i['choices'] !== []); $differs = array_any($plan['items'], fn ($i) => $i['status'] === 'differs' && $i['error'] === ''); ?>
<nav class="path" aria-label="Path"><ol><li><a href="<?= url("/{$ctx['path']}/packs") ?>">Content packs</a></li></ol></nav>
<h1>Add from <?= e($plan['name']) ?></h1>
<div class="theme-packages">
<?php if ($plan['about'] !== ''): ?><p><?= e($plan['about']) ?></p><?php endif ?>
<?php if ($plan['author'] !== ''): ?><p>Made by <?= e($plan['author']) ?>.</p><?php endif ?>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<p><?= $any ? 'Choose what to add to ' . e($ctx['world_name']) . '. All its campaigns share it.' : 'There is nothing to add to ' . e($ctx['world_name']) . '.' ?><?= $differs ? ' What you have made or changed here is kept unless you choose to replace it.' : '' ?></p>
<?php if ($plan['left']): ?><p class="quiet"><?= $plan['left'] === 1 ? 'One thing in the pack is' : "{$plan['left']} things in the pack are" ?> left out, since a rules library has only fields and note templates.</p><?php endif ?>
<form method="post" action="<?= url("/{$ctx['path']}/packs/$id") ?>"><?= csrf() ?><input type="hidden" name="state" value="<?= e($plan['state']) ?>">
<?php foreach ($plan['items'] as $i => $x): if ($x['kind'] !== $kind): $kind = $x['kind']; ?><h2><?= e($kind) ?></h2><?php endif ?>
<article class="package"><h3><?= e($x['name']) ?></h3>
  <?php if ($x['error'] !== ''): ?><p class="warn">This cannot be added. <?= e($x['error']) ?></p>
  <?php else: ?>
  <?php if ($x['colours'] !== null): ?><div class="pack-sample"><?= $this->part('theme_sample', ['k' => $x['colours']]) ?></div><?php endif ?>
  <?php if ($status[$x['status']] !== ''): ?><p><strong><?= $status[$x['status']] ?></strong><?php if ($x['status'] === 'differs' && $x['here'] !== $x['name'] && in_array($x['kind'], ['Fields', 'Random tables', 'Themes'], true) && !str_ends_with($x['name'], $x['here'])): ?>, where it is called <?= e($x['here']) ?><?php endif ?></p><?php endif ?>
  <?php if ($x['warning'] !== '' && $x['status'] !== 'same'): ?><p class="warn"><?= e($x['warning']) ?></p><?php endif ?>
  <?php if ($x['choices']): $chosen = is_array($_POST['do'] ?? null) && is_string($_POST['do'][$i] ?? null) ? $_POST['do'][$i] : ($x['warning'] !== '' && $x['kind'] === 'Fields' ? 'skip' : $x['choice']); ?><p><label>What to do <select name="do[<?= $i ?>]" aria-label="What to do with <?= e($x['name']) ?>"><?php foreach ($x['choices'] as $k => $label): ?><option value="<?= $k ?>"<?= $k === $chosen ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label></p><?php endif ?>
  <?php if ($x['colours'] === null && $x['lines']): ?><details><summary>See what is in it</summary><ul class="pack-lines"><?php foreach (array_slice($x['lines'], 0, 100) as $l): ?><li><?= e(mb_strlen($l) > 300 ? mb_substr($l, 0, 300) . '…' : $l) ?></li><?php endforeach ?></ul><?php if (count($x['lines']) > 100): ?><p>And <?= number_format(count($x['lines']) - 100) ?> more lines.</p><?php endif ?></details>
  <?php elseif ($x['lines']): ?><p><?= e(implode('. ', $x['lines'])) ?>.</p><?php endif ?>
  <?php endif ?></article>
<?php endforeach ?>
<div class="row"><?php if ($any): ?><button>Add to <?= e($ctx['world_name']) ?></button> <?php endif ?><button class="second" name="action" value="cancel" formnovalidate>Cancel and remove the file</button></div>
</form></div>
