<?php $owner = $ctx['role'] === 'owner'; $at = "/{$ctx['path']}"; ?>
<h1>Editors and settings</h1>
<h2>Who can edit this world</h2>
<div class="scroll"><table><thead><tr><th>Name</th><th>Role</th><?php if (count($people) > 1): ?><th></th><?php endif ?></tr></thead><tbody>
<?php foreach ($people as $p): $me = (int) $p['id'] === (int) $user['id']; ?><tr><td><?= face($p) ?> <?= e($p['username']) ?></td><td><?= $p['is_owner'] ? 'Owner' : 'Editor' ?></td>
<?php if (count($people) > 1): ?><td><?php if (!$p['is_owner'] && ($owner || $me)): ?><form method="post" action="<?= url("$at/editors/{$p['id']}") ?>"><?= csrf() ?><button class="second"><?= $me ? 'Stop being an editor' : 'Remove<span class="unseen"> ' . e($p['username']) . '</span>' ?></button></form><?php endif ?></td><?php endif ?></tr>
<?php endforeach ?></tbody></table></div>
<div class="narrow">
<form method="post" class="stack" action="<?= url("$at/wiki") ?>"><?= csrf() ?>
  <h2>Public wiki</h2>
  <p>The wiki is <strong><?= $ctx['wiki_on'] ? 'on' : 'off' ?></strong>. <?= $ctx['wiki_on'] ? 'Anyone can read, without logging in, what has been revealed to everyone. The front page links to it.' : 'When it is on, anyone can read, without logging in, what has been revealed to everyone, both here and in campaigns. The front page links to it.' ?> Search engines are asked to leave it out.</p>
  <p><a href="<?= url("/wiki/{$ctx['world_slug']}") ?>"><?= $ctx['wiki_on'] ? 'Open the wiki' : 'See how it would look' ?></a></p>
  <button name="on" value="<?= $ctx['wiki_on'] ? '0' : '1' ?>"<?= $ctx['wiki_on'] ? ' class="second"' : '' ?>><?= $ctx['wiki_on'] ? 'Turn off the wiki' : 'Turn on the wiki' ?></button>
</form>
<?php if ($owner): ?>
<form method="post" class="stack" action="<?= url("$at/editors") ?>"><?= csrf() ?>
  <h2>Add an editor</h2>
  <p>Editors can read and change every note that belongs to the world, secrets included. If they also play in one of its campaigns, that can spoil things for them. They cannot open notes that belong to a campaign they are not in.</p>
  <label>Username <input name="username" list="known" maxlength="40" autocomplete="off" required><datalist id="known"><?php foreach ($known as $k): ?><option value="<?= e($k) ?>"><?php endforeach ?></datalist><small>They need an account on this site.</small></label>
  <button>Add editor</button>
</form>
<form method="post" class="stack" action="<?= url("$at/settings") ?>"><?= csrf() ?>
  <h2>World</h2>
  <label>Name <input name="name" value="<?= e($ctx['name']) ?>" maxlength="120" required></label>
  <?php $system = $ctx['game_system']; $about = 'New campaigns start with this one. Each campaign can choose another, and the notes of the world have fields for all of them.'; require __DIR__ . '/system_select.php' ?>
  <button>Save settings</button>
</form>
<?php require __DIR__ . '/logo_form.php' ?>
<?php endif ?>
<?php require __DIR__ . '/files.php' ?>
</div>
