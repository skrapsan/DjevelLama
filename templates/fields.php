<h1>Fields</h1>
<p class="lead">A set has the fields that notes get in one game system.<?php if ($ctx['is_library']): ?> Choose the one this library uses <a href="<?= url("/{$ctx['path']}/settings") ?>">in its settings</a>. Changes you make here count only for the library.</p><?php else: ?> All campaigns in <?= e($ctx['world_name']) ?> share the sets, and each campaign chooses one <a href="<?= url("/{$ctx['path']}/settings") ?>">in its settings</a>.</p><?php endif ?>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<ul class="notes"><?php foreach ($sets as $id => $s): $id = (string) $id; ?><li><a href="<?= url("/{$ctx['path']}/fields/$id") ?>"><?= e($s['name']) ?></a>
  <small><?php if ($s['error']): ?><span class="error">Cannot be read</span><?php else: ?><?= e(implode(', ', array_filter([!$ctx['is_world'] && in_array($id, $mine, true) ? 'Used by this campaign' : (in_array($id, $used, true) ? ($ctx['is_library'] ? 'Used by this library' : 'Used in this world') : ''), $s['own'] ? 'Your own' : ($s['changed'] ? 'Changed' : 'Ready-made')]))) ?><?php endif ?></small></li><?php endforeach ?></ul>
<div class="narrow">
<form method="post" class="stack" action="<?= url("/{$ctx['path']}/fields") ?>"><?= csrf() ?>
  <h2>Make your own set</h2>
  <label>Name <input name="name" value="<?= e($error ? ($_POST['name'] ?? '') : '') ?>" maxlength="60" required></label>
  <label>Start with <select name="copy"><option value="">No fields</option><?php foreach ($sets as $id => $s): ?><option value="<?= e($id) ?>">A copy of <?= e($s['name']) ?></option><?php endforeach ?></select></label>
  <button>Make set</button>
</form>
</div>
