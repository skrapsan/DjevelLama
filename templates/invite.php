<?php use DjevelLama\Controllers\Controller; ?>
<div class="narrow">
<h1>Join <?= e($invite['name']) ?></h1>
<p>You are invited with the role <strong><?= e(mb_strtolower(Controller::ROLES[$invite['role']])) ?></strong>.</p>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if (!$user) { $query = "?invite=$token"; require __DIR__ . '/providers.php'; } ?>
<form method="post" class="stack"><?= csrf() ?>
<?php if ($user): ?>
  <button>Join as <?= e($user['username']) ?></button>
<?php else: ?>
  <p>Create an account below. If you already have one with a password, <a href="<?= url('/login') ?>">log in</a> and open the invite link again.</p>
  <label>Username <input name="username" value="<?= e($_POST['username'] ?? '') ?>" required autocomplete="username"></label>
  <label>Password <input name="password" type="password" minlength="10" required autocomplete="new-password"><small>At least 10 characters.</small></label>
  <button>Create account and join</button>
<?php endif ?>
</form>
</div>
