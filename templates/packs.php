<?php use DjevelLama\App; $what = $ctx['is_library'] ? 'library' : 'world'; $groups = []; foreach ($contents as $key => $x) { $groups[$x['kind']][$key] = $x['name']; } $sent = isset($_POST['take']) || $about === 'make'; ?>
<nav class="path" aria-label="Path"><ol><li><a href="<?= url("/{$ctx['path']}/settings") ?>"><?= $ctx['is_library'] ? 'Settings' : ($ctx['is_world'] ? 'Editors and settings' : 'Members and settings') ?></a></li></ol></nav>
<h1>Content packs</h1>
<div class="theme-packages">
<p>A content pack is one file with <?= $ctx['is_library'] ? 'fields and note templates' : 'fields, random tables, ancestries, note templates and themes' ?>, to use in other worlds or share with others. It has no notes, and nothing about your players.</p>
<section id="import"><h2>Add from a pack</h2>
<?php if ($error && $about === 'import'): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" class="stack" enctype="multipart/form-data" action="<?= url("/{$ctx['path']}/packs/upload") ?>"><?= csrf() ?>
  <label>File <input type="file" name="file" accept=".zip,application/zip" required><small>This server accepts up to <?= $most ?> MB. You see what is in the pack before anything is added.</small></label>
  <button>Continue</button>
</form></section>
<section id="make"><h2>Make a pack</h2>
<?php if ($error && $about === 'make'): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if (!$contents): ?><p>There is nothing to put in a pack yet. What you change or make in <?= e($ctx['world_name']) ?> appears here. What is ready-made is on every site already.</p>
<?php else: ?><form method="post" class="stack export" action="<?= url("/{$ctx['path']}/packs") ?>"><?= csrf() ?>
  <label>Name <input name="name" value="<?= e(App::post('name')) ?>" maxlength="80" required></label>
  <label>What it is for <input name="about" value="<?= e(App::post('about')) ?>" maxlength="300"></label>
  <label>Made by <input name="author" value="<?= e(App::post('author')) ?>" maxlength="80"><small>Shown to everyone who opens the pack. Leave it empty if you like.</small></label>
  <?php foreach ($groups as $kind => $all): ?><fieldset><legend><?= e($kind) ?></legend><?php foreach ($all as $key => $name): ?><label class="check"><input type="checkbox" name="take[]" value="<?= e((string) $key) ?>"<?= !$sent || in_array((string) $key, (array) ($_POST['take'] ?? []), true) ? ' checked' : '' ?>> <span><?= e($name) ?></span></label><?php endforeach ?></fieldset><?php endforeach ?>
  <?php if (isset($groups['Random tables']) || isset($groups['Note templates'])): ?><p>Look through tables and templates first, so the pack does not give away secrets of your world.</p><?php endif ?>
  <button>Download pack</button>
</form><?php endif ?></section>
</div>
