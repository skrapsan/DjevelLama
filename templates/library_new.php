<div class="narrow">
<h1>New rules library</h1>
<p>A library holds spells, items, opponents and other rules, apart from any world. Write it once, and use it in all your campaigns.</p>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" class="stack"><?= csrf() ?>
  <label>Library name <input name="name" value="<?= e($_POST['name'] ?? '') ?>" maxlength="120" required autofocus></label>
  <label>Game system <select name="system"><option value="">None</option><?php foreach (\DjevelLama\Notes\Systems::all() as $k => $s): ?><option value="<?= e($k) ?>"<?= $k === ($_POST['system'] ?? '') ? ' selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach ?></select><small>Gives entries fields for statistics, such as armour class or the level of a spell.</small></label>
  <button>Create library</button>
</form>
</div>
