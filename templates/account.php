<div class="narrow">
<h1>Your account</h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" class="stack"><?= csrf() ?>
  <h2>Change password</h2>
  <label>Current password <input name="current" type="password" required autocomplete="current-password"></label>
  <label>New password <input name="password" type="password" minlength="10" required autocomplete="new-password"><small>At least 10 characters.</small></label>
  <button>Change password</button>
</form>
</div>
