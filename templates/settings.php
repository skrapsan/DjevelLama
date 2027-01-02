<?php use DjevelLama\Controllers\Controller; $owner = $ctx['role'] === 'gm'; ?>
<h1>Members and settings</h1>
<?php if ($invite): ?>
<section class="flash"><p>Send this link to the person you are inviting with the role <?= e(mb_strtolower(Controller::ROLES[$invite['role']])) ?>. It works for 7 days and is only shown now.</p>
<input readonly value="<?= e($invite['url']) ?>" aria-label="Invite link" data-select></section>
<?php endif ?>
<h2>Members</h2>
<div class="scroll"><table><thead><tr><th>Name</th><th>Role</th></tr></thead><tbody>
<?php foreach ($ctx['members'] as $m): ?><tr><td><?= face($m) ?> <?= e($m['username']) ?></td><td>
<?php if ($owner): ?><form method="post" class="actions" action="<?= url("/{$ctx['path']}/members/{$m['id']}") ?>"><?= csrf() ?>
<select name="role" aria-label="Role for <?= e($m['username']) ?>"><?php foreach (Controller::ROLES as $k => $r): ?><option value="<?= $k ?>"<?= $k === $m['role'] ? ' selected' : '' ?>><?= e($r) ?></option><?php endforeach ?><option value="remove">Remove from campaign</option></select>
<button class="second">Update</button></form><?php else: ?><?= e(Controller::ROLES[$m['role']]) ?><?php endif ?></td></tr><?php endforeach ?>
</tbody></table></div>
<?php if ($waiting): ?>
<h3>Waiting for an answer</h3>
<p>They are asked on their front page, and see nothing of the campaign before they join. If you change who something is revealed to before that, reveal it to them again afterwards.</p>
<div class="scroll"><table><thead><tr><th>Name</th><th>Role</th></tr></thead><tbody>
<?php foreach ($waiting as $m): ?><tr><td><?= face($m) ?> <?= e($m['username']) ?></td><td><?php if ($owner): ?><form method="post" class="actions" action="<?= url("/{$ctx['path']}/offers/{$m['id']}") ?>"><?= csrf() ?><?= e(Controller::ROLES[$m['role']]) ?> <button class="second">Stop asking</button> <small>Also removes their comments and journal entries</small></form><?php else: ?><?= e(Controller::ROLES[$m['role']]) ?><?php endif ?></td></tr><?php endforeach ?>
</tbody></table></div>
<?php endif ?>
<div class="narrow">
<?php if ($owner): ?>
<form method="post" class="stack" action="<?= url("/{$ctx['path']}/invites") ?>"><?= csrf() ?>
  <h2>Invite someone</h2>
  <label>Role <select name="role"><option value="player">Player: sees what is revealed to them</option><option value="observer">Observer: sees what the whole party knows</option><option value="cogm">Co-game master: sees and edits everything</option></select></label>
  <div class="row"><button>Create invite link</button>
  <?php if ($openInvites): ?><button name="action" value="withdraw" class="second">Withdraw all <?= $openInvites ?> open links</button><?php endif ?></div>
</form>
<form method="post" class="stack" action="<?= url("/{$ctx['path']}/settings") ?>"><?= csrf() ?>
  <h2>Campaign</h2>
  <label>Name <input name="name" value="<?= e($ctx['name']) ?>" maxlength="120" required></label>
  <label>Summary <textarea name="summary" rows="3" maxlength="1000"><?= "\n" . e($ctx['summary']) ?></textarea></label>
  <?php $system = $ctx['game_system']; $about = 'Gives notes fields for statistics, such as armour class. Nothing you have written is lost if you change it.'; require __DIR__ . '/system_select.php' ?>
  <button>Save settings</button>
</form>
<?php require __DIR__ . '/logo_form.php' ?>
<?php [$action, $choice, $follow, $follows] = ["/{$ctx['path']}/theme", $ctx['theme'], 'Same as the world', $this->themeOf(['theme' => $ctx['world_theme']] + $ctx, null)];
$about = 'How the campaign looks for everyone in it, except those who have chosen a theme for themselves.' . ($this->hasTheme(null, $user['theme']) ? ' You see ' . $this->theme(null, $user['theme'])['name'] . ' yourself, which you have chosen under your account.' : ''); $place = $ctx; require __DIR__ . '/theme_form.php' ?>
<?php endif ?>
<?php if ($owner): ?><section><h2>Rules libraries</h2>
  <p><?= $ctx['libraries'] ? 'This campaign uses ' . e(implode(', ', array_column($ctx['libraries'], 'name'))) . '.' : 'Use spells, items, opponents and other rules from a library.' ?> <a href="<?= url("/{$ctx['path']}/rules") ?>">Choose libraries</a></p></section><?php endif ?>
<?php require __DIR__ . '/theme_own.php'; require __DIR__ . '/files.php' ?>
<?php if ($owner): $away = $ctx['archived_at'] !== null; ?><form method="post" class="stack" action="<?= url("/{$ctx['path']}/archive") ?>"><?= csrf() ?>
  <h2><?= $away ? 'This campaign is archived' : 'Archive' ?></h2>
  <p><?= $away ? 'It is under Archived campaigns on the front page of everyone in it.' : 'When the campaign is over, put it away under Archived campaigns on the front page of everyone in it.' ?> Everyone can still read and write in it as before.</p>
  <button class="second" name="archive" value="<?= $away ? '0' : '1' ?>"><?= $away ? 'Bring it back' : 'Archive campaign' ?></button>
</form><?php endif ?>
</div>
