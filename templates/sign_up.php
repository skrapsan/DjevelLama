<?php use DjevelLama\App; ?>
<div class="narrow">
<h1>Ask for an account</h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<p>First you confirm your email address. Then an administrator looks at your request, and you get an email when it has been approved. If you have an invite link from a game master, open that instead, and you can start right away.</p>
<?php require __DIR__ . '/providers.php' ?>
<form method="post" action="<?= url('/sign-up') ?>" class="stack"><?= csrf() ?>
  <label>Username <input name="username" value="<?= e(App::post('username')) ?>" maxlength="40" required autocomplete="username"><small>The people you play with see this.</small></label>
  <label>Email address <input name="email" type="email" value="<?= e(App::post('email')) ?>" maxlength="254" required autocomplete="email"><small>Only administrators see this.</small></label>
  <label>Password <input name="password" type="password" minlength="10" required autocomplete="new-password"><small>At least 10 characters.</small></label>
  <label>Who are you? <textarea name="message" rows="3" maxlength="500"><?= "\n" . e(App::post('message')) ?></textarea><small>You can leave this empty, but it helps the administrator know you.</small></label>
  <?php if ($captcha) { require __DIR__ . '/captcha.php'; } ?>
  <div class="row"><button>Ask for an account</button> <a href="<?= url('/login') ?>">Back to login</a></div>
</form>
</div>
