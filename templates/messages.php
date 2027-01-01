<h1>Messages</h1>
<p>Each player has a private conversation with the game masters. All game masters in the campaign can read and answer, and other players see none of it.</p>
<?php if ($people): ?><ul class="people"><?php foreach ($people as $p): ?><li><?= face($p) ?> <a href="<?= url("/{$ctx['path']}/messages/{$p['id']}#latest") ?>"><?= e($p['username']) ?></a> <?php if ($p['unread']): ?><strong><?= (int) $p['unread'] ?> new</strong><?php endif ?> <small><?= $p['latest'] ? 'Last written ' . when($p['latest']) : 'Nothing written yet' ?></small></li><?php endforeach ?></ul>
<?php else: ?><p class="quiet">There are no players in the campaign yet.</p><?php endif ?>
