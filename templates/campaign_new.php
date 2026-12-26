<div class="narrow">
<h1>New campaign</h1>
<p>A world holds places, factions and people. Several campaigns can share one, and each keeps track of what its own players have discovered.</p>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" class="stack"><?= csrf() ?>
  <label>Campaign name <input name="name" value="<?= e($_POST['name'] ?? '') ?>" maxlength="120" required></label>
  <label>Summary <textarea name="summary" rows="3" maxlength="1000"><?= e($_POST['summary'] ?? '') ?></textarea><small>Every member can read this.</small></label>
  <?php if ($worlds): ?>
  <label>World <select name="world_id"><option value="0">A new world, named below</option>
    <?php foreach ($worlds as $w): ?><option value="<?= (int) $w['id'] ?>"><?= e($w['name']) ?></option><?php endforeach ?></select></label>
  <?php endif ?>
  <label>New world's name <input name="world_name" value="<?= e($_POST['world_name'] ?? '') ?>" maxlength="120"<?= $worlds ? '' : ' required' ?>></label>
  <button>Create campaign</button>
</form>
</div>
