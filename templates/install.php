<div class="narrow">
<h1>Install DjevelLama</h1>
<ul class="checks">
<?php foreach ($checks as $label => $ok): ?><li class="<?= $ok ? 'ok' : 'bad' ?>"><strong><?= $ok ? 'Ready' : 'Missing' ?></strong> <?= e($label) ?></li><?php endforeach ?>
</ul>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" class="stack install" enctype="multipart/form-data"><?= csrf() ?>
  <?php $old = ($_POST['start'] ?? '') === 'backup'; ?><fieldset><legend>How do you want to start?</legend>
    <label class="check"><input type="radio" name="start" value="new"<?= $old ? '' : ' checked' ?>> <span>With an empty site</span></label>
    <label class="check"><input type="radio" name="start" value="backup"<?= $old ? ' checked' : '' ?>> <span>Restore a backup <small>From <strong>Administration</strong>, <strong>Backups</strong> on another DjevelLama.</small></span></label></fieldset>
  <div class="from-backup"><h2>The backup</h2>
    <?php if ($backups): ?><label>In data/backups <select name="backup"><option value="">None of these</option><?php foreach ($backups as $b): ?><option<?= $b === ($_POST['backup'] ?? '') ? ' selected' : '' ?>><?= e($b) ?></option><?php endforeach ?></select></label><?php endif ?>
    <label><?= $backups ? 'Or upload one' : 'File' ?> <input type="file" name="file" accept=".zip,application/zip"><small>Up to <?= e($most) ?>. Put a larger file in <code>data/backups</code> with FTP, and reload this page to choose it.</small></label></div>
  <h2>Database</h2>
  <p>Create an empty MariaDB database in your web host's control panel first.</p>
  <label>Host <input name="db_host" value="<?= e($_POST['db_host'] ?? 'localhost') ?>" required></label>
  <label>Database name <input name="db_name" value="<?= e($_POST['db_name'] ?? '') ?>" required></label>
  <label>Database user <input name="db_user" value="<?= e($_POST['db_user'] ?? '') ?>" required autocomplete="off"></label>
  <label>Database password <input name="db_password" type="password" autocomplete="off"></label>
  <label>Table prefix <input name="db_prefix" value="<?= e($_POST['db_prefix'] ?? 'dl_') ?>"><small>Keeps the tables apart if other software shares the database.</small></label>
  <h2>Your administrator account</h2>
  <p class="from-backup">Write the username and password of an administrator in the backup.</p>
  <label>Username <input name="username" value="<?= e($_POST['username'] ?? '') ?>" required autocomplete="username"></label>
  <label>Password <input name="password" type="password" minlength="10" required autocomplete="new-password"><small class="from-new">At least 10 characters.</small></label>
  <button>Install</button>
</form>
</div>
