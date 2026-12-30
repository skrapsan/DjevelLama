<?php
// The sidebar's tree. Needs $navTree, $here (the open note's uid or ''), $treePath, $treeKey and $treeMoves.
$open = $navTree->ancestors($here) + [$here => true];
$branch = function (string $parent) use (&$branch, $navTree, $open, $here, $treePath): void { ?>
  <ul>
  <?php foreach ($navTree->children($parent) as $n): ?>
    <li data-uid="<?= e($n['uid']) ?>"><a href="<?= url("/$treePath/note/{$n['uid']}") ?>"<?= $n['uid'] === $here ? ' aria-current="page"' : '' ?>><?= icon($n['type'], true) ?> <?= e($n['title']) ?></a>
    <?php if ($navTree->children($n['uid'])): ?><details data-uid="<?= e($n['uid']) ?>"<?= isset($open[$n['uid']]) ? ' open' : '' ?>><summary aria-label="Notes under <?= e($n['title']) ?>"></summary><?php $branch($n['uid']) ?></details><?php endif ?></li>
  <?php endforeach ?>
  </ul>
<?php }; ?>
  <div class="tree" data-campaign="<?= e($treeKey) ?>"<?php if ($treeMoves): ?> data-move="<?= url("/$treePath/note/") ?>"<?php endif ?>>
  <?php if ($navTree->notes): $branch(''); else: ?><p>No notes yet.</p><?php endif ?>
  </div>
