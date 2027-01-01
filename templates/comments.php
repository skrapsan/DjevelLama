<?php // The discussion under a note, for everyone in the campaign who can read it. ?>
<section class="talk" id="comments"><h2>Comments</h2>
<?php if ($comments): $items = $comments; $mayEdit = $ctx['view_as'] === null; ?><ol><?php require __DIR__ . '/talk.php' ?></ol><?php endif ?>
<?php if ($ctx['view_as'] === null): ?>
<form method="post" class="stack" action="<?= url("/{$ctx['path']}/note/{$note['uid']}/comments") ?>"><?= csrf() ?>
  <label><?= $comments ? 'Add a comment' : 'Write the first comment' ?> <textarea name="body" rows="3" maxlength="5000" required></textarea></label>
  <small><?php if ($ctx['can_reveal'] && empty($reveals[''])): ?><strong>This note is hidden.</strong> Only game masters can read comments now, but players will see them all when you reveal the note.<?php else: ?>Everyone in the campaign who can read this note sees the comments, also those it is revealed to later. You can link with [[Note title]].<?php endif ?></small>
  <button>Comment</button></form>
<?php elseif (!$comments): ?><p class="quiet">No comments yet.</p><?php endif ?></section>
