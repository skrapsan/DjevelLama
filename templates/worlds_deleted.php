<h1>Deleted worlds and libraries</h1>
<?php if (!$worlds): ?>
<p>There are none. Worlds and libraries you delete wait here, and can be restored.</p>
<?php else: ?>
<p>Nobody can open these. When you restore one, its campaigns, members and everything revealed are as before.</p>
<ul class="trash">
<?php foreach ($worlds as $w): $at = "/worlds/deleted/{$w['id']}"; $notes = (int) $w['notes']; $campaigns = (int) $w['campaigns']; ?>
  <li>
    <div class="what"><?= icon($w['is_library'] ? 'knowledge' : 'location', true) ?></div>
    <div><strong><?= e($w['name']) ?></strong>
      <p><?= $w['is_library'] ? 'Library' : 'World' ?> with <?= $notes === 1 ? 'one note' : "$notes notes" ?><?= $campaigns ? ' and ' . ($campaigns === 1 ? 'one campaign' : "$campaigns campaigns") : '' ?>. Deleted <?= when($w['deleted_at']) ?>. Gone for good after <?= when($w['gone_at']) ?>.</p></div>
    <form method="post" action="<?= url($at) ?>"><?= csrf() ?><button class="second" name="action" value="restore" aria-label="Restore <?= e($w['name']) ?>">Restore</button></form>
    <details class="danger"><summary>Remove for good</summary><form method="post" action="<?= url($at) ?>"><?= csrf() ?>
      <p>This cannot be undone. Everything in it is removed now, also what others wrote.</p><button name="action" value="remove">Remove for good</button></form></details>
  </li>
<?php endforeach ?>
</ul>
<?php endif ?>
