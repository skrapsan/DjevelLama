<?php // Comments or messages, oldest first. $items have a writer and their text as HTML. $mayEdit says which get controls.
foreach ($items as $i => $x): ?><li<?= $i === count($items) - 1 ? ' id="latest"' : '' ?>><?= face($x) ?> <div><p class="by"><strong><?= e($x['username']) ?></strong> <small><?= when($x['created_at']) ?><?= isset($x['edited_at']) ? ', edited' : '' ?></small></p>
<div class="said"><?= $x['html'] ?></div><?php if ($mayEdit && ((int) $x['user_id'] === (int) $user['id'] || $ctx['is_gm'])): $at = url("/{$ctx['path']}/note/{$note['uid']}/comments/{$x['id']}"); $mine = (int) $x['user_id'] === (int) $user['id']; ?>
<details><summary><?= $mine ? 'Edit or delete' : 'Delete' ?></summary><form method="post" class="stack" action="<?= $at ?>"><?= csrf() ?><?php if ($mine): ?><label>Comment <textarea name="body" rows="4" maxlength="5000"><?= "\n" . e($x['body']) ?></textarea></label><?php endif ?>
<div class="row"><?php if ($mine): ?><button>Save</button> <?php endif ?><button class="second" name="action" value="delete" formnovalidate>Delete comment</button></div></form></details><?php endif ?></div></li>
<?php endforeach ?>
