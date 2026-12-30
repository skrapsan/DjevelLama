<div class="narrow">
<h1>New world</h1>
<p>A world holds places, factions and people that all its campaigns can use. You can write about it now and add campaigns later.</p>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" class="stack"><?= csrf() ?>
  <label>World name <input name="name" value="<?= e($_POST['name'] ?? '') ?>" maxlength="120" required autofocus></label>
  <button>Create world</button>
</form>
</div>
