<h1>Initiative</h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<p>No fight is going on. Start one to keep track of turns, health and conditions. Players see nothing until you begin the first round.</p>
<form method="post" class="stack narrow" action="<?= url("/{$ctx['path']}/fight") ?>"><?= csrf() ?>
  <label>Encounter <select name="note"><option value="">None, only the player characters</option><?php foreach ($encounters as $n): ?><option value="<?= e($n['uid']) ?>"><?= e($n['title']) ?></option><?php endforeach ?></select></label>
  <button>Set up the fight</button>
</form>
