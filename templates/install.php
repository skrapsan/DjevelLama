<div class="narrow">
<h1>Install DjevelLama</h1>
<ul class="checks">
<?php foreach ($checks as $label => $ok): ?><li class="<?= $ok ? 'ok' : 'bad' ?>"><strong><?= $ok ? 'Ready' : 'Missing' ?></strong> <?= e($label) ?></li><?php endforeach ?>
</ul>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" class="stack"><?= csrf() ?>
  <h2>Database</h2>
  <p>Create an empty MariaDB database in your web host's control panel first.</p>
  <label>Host <input name="db_host" value="<?= e($_POST['db_host'] ?? 'localhost') ?>" required></label>
  <label>Database name <input name="db_name" value="<?= e($_POST['db_name'] ?? '') ?>" required></label>
  <label>Database user <input name="db_user" value="<?= e($_POST['db_user'] ?? '') ?>" required autocomplete="off"></label>
  <label>Database password <input name="db_password" type="password" autocomplete="off"></label>
  <label>Table prefix <input name="db_prefix" value="<?= e($_POST['db_prefix'] ?? 'dl_') ?>"><small>Keeps the tables apart if other software shares the database.</small></label>
  <h2>Your administrator account</h2>
  <label>Username <input name="username" value="<?= e($_POST['username'] ?? '') ?>" required autocomplete="username"></label>
  <label>Password <input name="password" type="password" minlength="10" required autocomplete="new-password"><small>At least 10 characters.</small></label>
  <button>Install</button>
</form>
</div>
