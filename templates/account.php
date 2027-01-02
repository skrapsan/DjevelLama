<div class="narrow">
<h1>Your account</h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" action="<?= url('/account/picture') ?>" enctype="multipart/form-data" class="stack" data-square><?= csrf() ?>
  <h2>Your picture</h2>
  <div class="picture"><?= face($user, 'huge') ?><p><?= $user['picture'] === null ? 'The people you play with see your first letter until you add a picture.' : 'The people you play with see this, and so do the administrators of this site.' ?></p></div>
  <label><?= $user['picture'] === null ? 'Picture' : 'New picture' ?> <input type="file" name="image" accept="image/jpeg,image/png,image/webp" required><small>The middle of it is used, as a square. JPEG, PNG or WebP.</small></label>
  <noscript><p>Without JavaScript, the picture can be up to 1 MB.</p></noscript>
  <div class="row"><button><?= $user['picture'] === null ? 'Add picture' : 'Change picture' ?></button><?php if ($user['picture'] !== null): ?> <button name="action" value="remove" class="second" formnovalidate>Remove picture</button><?php endif ?></div>
</form>
<form method="post" class="stack"><?= csrf() ?>
  <h2><?= $user['password_hash'] === '' ? 'Choose a password' : 'Change password' ?></h2>
  <?php if ($user['password_hash'] === ''): ?><p>You have no password yet. With one, you can also log in with your username.</p><?php else: ?><label>Current password <input name="current" type="password" required autocomplete="current-password"></label><?php endif ?>

  <label>New password <input name="password" type="password" minlength="10" required autocomplete="new-password"><small>At least 10 characters.</small></label>
  <button><?= $user['password_hash'] === '' ? 'Save password' : 'Change password' ?></button>
</form>
<?php [$action, $choice, $follow, $follows] = ['/account/theme', $user['theme'], 'As others have chosen', $this->siteTheme()];
$about = 'Game masters can choose how their campaigns look. Choose a theme here to see that one everywhere instead, for example if another is hard to read.'; $place = null; require __DIR__ . '/theme_form.php' ?>
<?php if ($mail): ?>
<form method="post" action="<?= url('/account/email') ?>" class="stack" id="email"><?= csrf() ?>
  <h2>Email address</h2>
  <p><?php if ($user['email']): ?>Your address is <strong><?= e($user['email']) ?></strong>.<?php else: ?>You have no email address here. Add one, and you can choose a new password by yourself if you forget yours.<?php endif ?></p>
  <label><?= $user['email'] ? 'New email address' : 'Email address' ?> <input name="email" type="email" maxlength="254" autocomplete="email"><small>Only you and the administrators of this site can see it. It is used for messages about your account.</small></label>
  <?php if ($user['password_hash'] !== ''): ?><label>Current password <input name="current" type="password" required autocomplete="current-password"></label><?php endif ?>

  <div class="row"><button><?= $user['email'] ? 'Change address' : 'Add address' ?></button><?php if ($user['email']): ?> <button name="action" value="remove" class="second">Remove address</button><?php endif ?></div>
</form>
<?php endif ?>
<?php if ($providers || $connected): ?>
<section id="login">
<h2>Other ways to log in</h2>
<?php foreach (DjevelLama\Providers::NAMES as $id => $name): if (isset($connected[$id]) || isset($providers[$id])): ?>
<form method="post" action="<?= url("/account/login/$id") ?>" class="stack"><?= csrf() ?>
  <h3><?= e($name) ?></h3>
  <p><?php if (isset($connected[$id])): ?>Connected to <strong><?= e($connected[$id]) ?></strong>.<?= isset($providers[$id]) ? '' : " Login with $name is turned off on this site." ?><?php else: ?>Not connected.<?php endif ?></p>
  <?php if ($user['password_hash'] !== ''): ?><label>Current password <input name="current" type="password" required autocomplete="current-password"></label><?php endif ?>

  <?php if (isset($connected[$id])): ?><button name="action" value="disconnect" class="second">Disconnect <?= e($name) ?></button>
  <?php else: ?><button name="action" value="connect">Connect <?= e($name) ?></button><?php endif ?>

</form>
<?php endif; endforeach ?>
</section>
<?php endif ?>
</div>
