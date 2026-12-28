<div class="narrow">
<h1>Forgot your password?</h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<p>Write the email address of your account, and you will get a link for choosing a new password. The email also has your username.</p>
<form method="post" action="<?= url('/forgot') ?>" class="stack"><?= csrf() ?>
  <label>Email address <input name="email" type="email" value="<?= e($_POST['email'] ?? '') ?>" maxlength="254" required autocomplete="email"></label>
  <?php if ($captcha): ?>
  <altcha-widget challenge="<?= url('/captcha') ?>" name="altcha" auto="onfocus"></altcha-widget>
  <noscript><p>This form needs JavaScript. You can also ask the administrator of this site for a new password.</p></noscript>
  <link rel="stylesheet" href="<?= asset('altcha-3.9.2/altcha.css') ?>">
  <script type="module" src="<?= asset('captcha.js') ?>"></script>
  <?php endif ?>
  <div class="row"><button>Send the link</button> <a href="<?= url('/login') ?>">Back to login</a></div>
</form>
<p class="quiet">Is there no email address on your account? The administrator of this site can set a new password for you.</p>
</div>
