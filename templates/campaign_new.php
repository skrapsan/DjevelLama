<div class="narrow">
<h1>New campaign</h1>
<p>A world holds places, factions and people. Choose one you already have to reuse its notes. Each campaign keeps track of what its own players have discovered.</p>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" class="stack"><?= csrf() ?>
  <label>Campaign name <input name="name" value="<?= e($_POST['name'] ?? '') ?>" maxlength="120" required></label>
  <label>Summary <textarea name="summary" rows="3" maxlength="1000"><?= e($_POST['summary'] ?? '') ?></textarea><small>Every member can read this.</small></label>
  <?php $chosen = (int) ($_POST['world_id'] ?? 0); ?>
  <fieldset class="choices">
    <legend>Which world does it take place in?</legend>
    <div class="choice">
      <label><input type="radio" name="world_id" value="0"<?= $chosen === 0 ? ' checked' : '' ?>> A new world</label>
      <input name="world_name" value="<?= e($_POST['world_name'] ?? '') ?>" maxlength="120" placeholder="Name of the new world" aria-label="Name of the new world">
    </div>
    <?php foreach ($worlds as $w): ?>
    <label class="choice"><input type="radio" name="world_id" value="<?= (int) $w['id'] ?>"<?= $chosen === (int) $w['id'] ? ' checked' : '' ?>> <?= e($w['name']) ?>
      <small><?= $w['campaigns'] === null ? 'No campaigns yet' : 'Used by ' . e($w['campaigns']) ?></small></label>
    <?php endforeach ?>
  </fieldset>
  <label>Game system <select name="system"><option value="">Same as the world</option><option value="none"<?= ($_POST['system'] ?? '') === 'none' ? ' selected' : '' ?>>None</option><?php foreach (\DjevelLama\Notes\Systems::all() as $k => $s): ?><option value="<?= e($k) ?>"<?= $k === ($_POST['system'] ?? '') ? ' selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach ?></select><small>Gives notes fields for statistics, such as armour class. You can change it later.</small></label>
  <p class="quiet">Only members can read a campaign. Administrators of this site can see its name, its world and who runs it.</p>
  <button>Create campaign</button>
</form>
</div>
