<?php use DjevelLama\App; use DjevelLama\Controllers\Controller; ?>
<div class="narrow">
<h1>Choose a username</h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<p>You came from <?= e($provider) ?> as <strong><?= e($who['label']) ?></strong>, and have no account here yet.
<?php if ($invite): ?>You are invited to <strong><?= e($invite['name']) ?></strong> with the role <?= e(mb_strtolower(Controller::ROLES[$invite['role']])) ?>.<?php else: ?>An administrator looks at your request first, and you get an email at <strong><?= e($who['email']) ?></strong> when it has been approved.<?php endif ?></p>
<p>Do you have an account here already? <a href="<?= url('/login') ?>">Log in with your password</a> and connect <?= e($provider) ?> on your account page<?= $invite ? '. Then open the invite link again' : '' ?>.</p>
<form method="post" class="stack"><?= csrf() ?>
  <label>Username <input name="username" value="<?= e($username) ?>" maxlength="40" required autofocus autocomplete="username"><small>The people you play with see this.</small></label>
  <?php if (!$invite): ?><label>Who are you? <textarea name="message" rows="3" maxlength="500"><?= "\n" . e(App::post('message')) ?></textarea><small>You can leave this empty, but it helps the administrator know you.</small></label><?php endif ?>

  <button><?= $invite ? 'Create account and join' : 'Ask for an account' ?></button>
</form>
</div>
