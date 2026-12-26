<h1>Earlier versions of <?= e($note['title']) ?></h1>
<?php if (!$revisions): ?><p>This note has not been changed since it was created.</p>
<?php else: ?><p>The latest 50 versions are kept. Times are in UTC.</p>
<ul class="notes"><?php foreach ($revisions as $r): ?><li><a href="<?= url("/c/{$ctx['slug']}/note/{$note['uid']}/history/{$r['id']}") ?>">Replaced <?= e($r['time']->format('j F Y, H:i:s')) ?></a></li><?php endforeach ?></ul>
<?php endif ?>
<p><a href="<?= url("/c/{$ctx['slug']}/note/{$note['uid']}") ?>">Back to the note</a></p>
