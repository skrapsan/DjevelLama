<?php use DjevelLama\Notes\Types; ?>
<h1>Trash</h1>
<?php if (!$items): ?>
<p>The trash is empty. Notes and pictures you delete end up here, and can be restored.</p>
<?php else: ?>
<p>Restored notes are revealed to the same people as before. Things stay here until you remove them.</p>
<ul class="trash">
<?php foreach ($items as $i): $at = "/{$ctx['path']}/trash/{$i['id']}"; ?>
  <li>
    <div class="what"><?= $i['type'] === null ? '<img src="' . url($at) . '" alt="" loading="lazy">' : icon($i['type'], true) ?></div>
    <div><strong><?= e($i['title']) ?></strong>
      <p>Deleted <?= e($i['time']->format('j F Y, H:i')) ?> UTC. <?php if (!$i['known']): ?>When restored, it will belong to this campaign only<?= $i['type'] === null ? '' : ' and be hidden from players' ?>, because where it was before was not saved.<?php elseif (str_starts_with($i['folder'], 'campaigns/')): ?>Belonged to this campaign.<?php else: ?>Belonged to <?= e($ctx['world_name']) ?>.<?php endif ?></p></div>
    <form method="post" action="<?= url("$at/restore") ?>"><?= csrf() ?><button class="second" aria-label="Restore <?= e($i['title']) ?>">Restore</button></form>
    <details class="danger"><summary>Remove for good</summary><form method="post" action="<?= url("$at/remove") ?>"><?= csrf() ?>
      <p>This cannot be undone.<?= $i['type'] === null ? '' : ' Its earlier versions are removed too.' ?></p><button>Remove for good</button></form></details>
  </li>
<?php endforeach ?>
</ul>
<details class="danger"><summary>Empty the trash</summary><form method="post" action="<?= url("/{$ctx['path']}/trash") ?>"><?= csrf() ?>
  <input type="hidden" name="ids" value="<?= e(implode(' ', array_keys($items))) ?>">
  <p>Everything on this page is removed for good, also what <?= $ctx['is_library'] ? 'campaigns that use the library could read' : ($ctx['is_world'] ? 'all the campaigns of ' . e($ctx['world_name']) . ' could use' : 'belonged to ' . e($ctx['world_name']) . ' and other campaigns could use') ?>. This cannot be undone.</p><button>Remove all <?= count($items) ?></button></form></details>
<?php endif ?>
