<div class="narrow">
<h1>Log in</h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" action="<?= url('/login') ?>" class="stack"><?= csrf() ?>
  <label>Username <input name="username" value="<?= e($_POST['username'] ?? '') ?>" required autofocus autocomplete="username"></label>
  <label>Password <input name="password" type="password" required autocomplete="current-password"></label>
  <button>Log in</button>
</form>
<p class="quiet">New here? Ask your game master for an invite link.</p>
</div>
