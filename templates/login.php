<div class="<?= $wikis ? 'entrance' : 'narrow' ?>">
<div>
<h1>Log in</h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" action="<?= url('/login') ?>" class="stack"><?= csrf() ?>
  <label>Username<?= $mail ? ' or email address' : '' ?> <input name="username" value="<?= e($_POST['username'] ?? '') ?>" required autofocus autocomplete="username"></label>
  <label>Password <input name="password" type="password" required autocomplete="current-password"></label>
  <button>Log in</button>
</form>
<?php require __DIR__ . '/providers.php' ?>
<?php if ($mail): ?><p><a href="<?= url('/forgot') ?>">Forgot your password?</a></p>
<?php else: ?><p class="quiet">Forgot your password? The administrator of this site can set a new one for you.</p>
<?php endif ?><p class="quiet">New here? Open the invite link from your game master<?php if ($signUp): ?>, or <a href="<?= url('/sign-up') ?>">ask for an account</a><?php endif ?>.</p>
</div>
<?php require __DIR__ . '/wikis.php' ?>
</div>
