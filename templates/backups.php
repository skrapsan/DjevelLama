<?php use DjevelLama\Backup; $size = fn (int $b): string => $b < 1 << 20 ? max(1, intdiv($b, 1024)) . ' KB' : number_format($b / (1 << 20), 1) . ' MB'; ?>
<div class="narrow">
<nav class="path" aria-label="Path"><ol><li><a href="<?= url('/admin') ?>">Administration</a></li></ol></nav>
<h1>Backups</h1>
<p>A backup holds the whole site: all worlds and campaigns, pictures, accounts and settings. You can restore it in a new installation of DjevelLama.</p>
<p><strong>It also holds private text</strong>, such as journal entries for “Only me”, messages between players and game masters, private to-do lists, and campaigns you are not part of. Keep the file where nobody else can open it. It has email addresses and the keys for login with Google and Discord too, and passwords in a form that cannot be read.</p>
<?php if ($problem): ?><p class="error" role="alert">The scheduled backup <?= when(gmdate('Y-m-d H:i:s', $tried)) ?> failed. <?= e($problem) ?></p><?php endif ?>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" action="<?= url('/admin/backups') ?>"><?= csrf() ?><button name="action" value="make">Make a backup now</button></form>
<section id="list"><h2>On this server</h2>
<?php if (!$backups): ?><p>There are none yet.</p><?php else: ?>
<p>If the server is lost, these are lost with it. Download one now and then, and keep it somewhere else.</p>
<ul class="backups"><?php foreach ($backups as $b): $at = when(gmdate('Y-m-d H:i:s', $b['time'])); ?><li>
  <div><strong><?= $at ?></strong> <small><?= $size($b['size']) ?>, <?= $b['auto'] ? 'scheduled' : 'made by hand' ?></small></div>
  <details><summary>Download</summary><form method="post" class="row" action="<?= url("/admin/backups/{$b['id']}") ?>"><?= csrf() ?>
    <?php if ($user['password_hash'] !== ''): ?><label>Your password <input name="password" type="password" required autocomplete="current-password"></label><?php endif ?> <button name="action" value="download">Download</button></form></details>
  <details><summary>Delete</summary><form method="post" action="<?= url("/admin/backups/{$b['id']}") ?>"><?= csrf() ?><p>This cannot be undone.</p><button name="action" value="delete">Delete backup</button></form></details>
</li><?php endforeach ?></ul><?php endif ?></section>
<form method="post" class="stack" action="<?= url('/admin/backups') ?>"><?= csrf() ?>
  <h2>Schedule</h2>
  <label>Make one by itself <select name="every"><?php foreach (Backup::EVERY as $k => $label): ?><option value="<?= $k ?>"<?= $k === $every ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select><small>It is made when somebody opens a page after the time has come, so a site nobody visits gets none.</small></label>
  <label>How many to keep <input name="keep" type="number" min="1" max="60" value="<?= $keep ?>" required><small>The oldest scheduled ones are deleted. Those made by hand stay until you delete them.</small></label>
  <div class="row"><button name="action" value="schedule">Save schedule</button></div>
</form>
<h2>Restore</h2>
<p>Install DjevelLama in a new folder or on another server, and choose <strong>Restore a backup</strong> in its installer. This site is not changed. The <a href="https://github.com/skrapsan/DjevelLama#backups">guide</a> also shows what to do when this site itself is broken.</p>
</div>
