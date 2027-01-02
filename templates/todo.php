<?php use DjevelLama\Todo; use DjevelLama\Controllers\TodoController;
/** @var ?array $home the campaign or world of the page; @var string $problem */
$lists = ['mine' => ['Only for you', 'Only you see this list. A backup of the whole site includes it.', $this->todo->all(['user_id' => (int) $user['id']])]];
if ($home && TodoController::shares($home)) {
    $lists = ['shared' => [$home['name'], 'The game masters share this list. Players never see it.', $this->todo->all(['campaign_id' => (int) $home['id']])]] + $lists;
}
$left = array_sum(array_map(fn ($l) => count(array_filter($l[2], fn ($i) => $i['done_at'] === null)), $lists)); ?>
<summary>To do<?= $left ? " <span>$left<span class=\"unseen\"> left</span></span>" : '' ?></summary>
<div class="todo-lists">
<p class="error" role="alert"<?= $problem === '' ? ' hidden' : '' ?>><?= e($problem) ?></p>
<?php foreach ($lists as $which => [$name, $about, $items]): ?>
<form method="post" action="<?= url('/todo') ?>"><?= csrf() ?>
  <input type="hidden" name="list" value="<?= $which ?>"><input type="hidden" name="where" value="<?= e($home['path'] ?? '') ?>">
  <h2><?= e($name) ?></h2>
  <div class="todo-add"><input name="text" maxlength="<?= Todo::LONGEST ?>" aria-label="Add to <?= $which === 'mine' ? 'your own list' : 'the list of ' . e($name) ?>" placeholder="Something to do" autocomplete="off" required><button>Add</button></div>
  <?php if ($items): ?><ul><?php foreach ($items as $i): $done = $i['done_at'] !== null; ?><li><button class="tick" name="<?= $done ? 'undone' : 'done' ?>" value="<?= (int) $i['id'] ?>" aria-pressed="<?= $done ? 'true' : 'false' ?>" formnovalidate><span><?= e($i['body']) ?></span></button><?php if (!$done): ?><details class="todo-edit"><summary aria-label="Change “<?= e($i['body']) ?>”">Change</summary>
    <input name="body[<?= (int) $i['id'] ?>]" value="<?= e($i['body']) ?>" maxlength="<?= Todo::LONGEST ?>" aria-label="What to do" autocomplete="off">
    <div class="row"><button name="save" value="<?= (int) $i['id'] ?>" formnovalidate>Save</button><button class="second" name="up" value="<?= (int) $i['id'] ?>" formnovalidate>Move up</button><button class="second" name="down" value="<?= (int) $i['id'] ?>" formnovalidate>Move down</button><button class="plain" name="remove" value="<?= (int) $i['id'] ?>" formnovalidate>Remove</button></div></details><span class="todo-grip" aria-hidden="true" title="Drag to move"></span><?php endif ?></li><?php endforeach ?></ul><?php endif ?>
  <?php if ($items && end($items)['done_at'] !== null): ?><button class="plain" name="clear" value="1" formnovalidate>Remove what is done</button><?php endif ?>
  <small><?= e($about) ?></small>
</form>
<?php endforeach ?>
</div>
