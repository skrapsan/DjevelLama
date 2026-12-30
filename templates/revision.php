<div class="head"><h1>Earlier version of <?= e($note['title']) ?></h1>
<a class="button" href="<?= url("/{$ctx['path']}/note/{$note['uid']}/edit?revision=" . $rev) ?>">Restore this version</a></div>
<pre class="source"><?= e($source) ?></pre>
<p><a href="<?= url("/{$ctx['path']}/note/{$note['uid']}/history") ?>">All versions</a></p>
