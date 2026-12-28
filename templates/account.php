<div class="narrow">
<h1>Your account</h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" class="stack"><?= csrf() ?>
  <h2>Change password</h2>
  <label>Current password <input name="current" type="password" required autocomplete="current-password"></label>
  <label>New password <input name="password" type="password" minlength="10" required autocomplete="new-password"><small>At least 10 characters.</small></label>
  <button>Change password</button>
</form>
<?php if ($mail): ?>
<form method="post" action="<?= url('/account/email') ?>" class="stack" id="email"><?= csrf() ?>
  <h2>Email address</h2>
  <p><?php if ($user['email']): ?>Your address is <strong><?= e($user['email']) ?></strong>.<?php else: ?>You have no email address here. Add one, and you can choose a new password by yourself if you forget yours.<?php endif ?></p>
  <label><?= $user['email'] ? 'New email address' : 'Email address' ?> <input name="email" type="email" maxlength="254" autocomplete="email"><small>Only you and the administrators of this site can see it. It is used for messages about your account.</small></label>
  <label>Current password <input name="current" type="password" required autocomplete="current-password"></label>
  <div class="row"><button><?= $user['email'] ? 'Change address' : 'Add address' ?></button><?php if ($user['email']): ?> <button name="action" value="remove" class="second">Remove address</button><?php endif ?></div>
</form>
<?php endif ?>
</div>
