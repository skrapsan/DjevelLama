<div class="narrow">
<h1>Choose a new password</h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" action="<?= url("/reset/$token") ?>" class="stack"><?= csrf() ?>
  <label>Username <input name="username" value="<?= e($link['username']) ?>" readonly autocomplete="username"></label>
  <label>New password <input name="password" type="password" minlength="10" required autofocus autocomplete="new-password"><small>At least 10 characters.</small></label>
  <button>Change password</button>
</form>
</div>
