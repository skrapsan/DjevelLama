<?php use DjevelLama\Controllers\Controller; $owner = $ctx['role'] === 'gm'; ?>
<h1>Members and settings</h1>
<?php if ($invite): ?>
<section class="flash"><p>Send this link to the person you are inviting with the role <?= e(mb_strtolower(Controller::ROLES[$invite['role']])) ?>. It works for 7 days and is only shown now.</p>
<input readonly value="<?= e($invite['url']) ?>" aria-label="Invite link" data-select></section>
<?php endif ?>
<h2>Members</h2>
<div class="scroll"><table><thead><tr><th>Name</th><th>Role</th></tr></thead><tbody>
<?php foreach ($ctx['members'] as $m): ?><tr><td><?= face($m) ?> <?= e($m['username']) ?></td><td>
<?php if ($owner): ?><form method="post" class="actions" action="<?= url("/c/{$ctx['slug']}/members/{$m['id']}") ?>"><?= csrf() ?>
<select name="role" aria-label="Role for <?= e($m['username']) ?>"><?php foreach (Controller::ROLES as $k => $r): ?><option value="<?= $k ?>"<?= $k === $m['role'] ? ' selected' : '' ?>><?= e($r) ?></option><?php endforeach ?><option value="remove">Remove from campaign</option></select>
<button class="second">Update</button></form><?php else: ?><?= e(Controller::ROLES[$m['role']]) ?><?php endif ?></td></tr><?php endforeach ?>
</tbody></table></div>
<div class="narrow">
<?php if ($owner): ?>
<form method="post" class="stack" action="<?= url("/c/{$ctx['slug']}/invites") ?>"><?= csrf() ?>
  <h2>Invite someone</h2>
  <label>Role <select name="role"><option value="player">Player: sees what is revealed to them</option><option value="observer">Observer: sees what the whole party knows</option><option value="cogm">Co-game master: sees and edits everything</option></select></label>
  <div class="row"><button>Create invite link</button>
  <?php if ($openInvites): ?><button name="action" value="withdraw" class="second">Withdraw all <?= $openInvites ?> open links</button><?php endif ?></div>
</form>
<form method="post" class="stack" action="<?= url("/c/{$ctx['slug']}/settings") ?>"><?= csrf() ?>
  <h2>Campaign</h2>
  <label>Name <input name="name" value="<?= e($ctx['name']) ?>" maxlength="120" required></label>
  <label>Summary <textarea name="summary" rows="3" maxlength="1000"><?= "\n" . e($ctx['summary']) ?></textarea></label>
  <button>Save settings</button>
</form>
<?php endif ?>
<section><h2>Templates</h2>
  <p>Choose what a new note of each type starts with. <a href="<?= url("/c/{$ctx['slug']}/templates") ?>">Change templates</a></p></section>
<form method="post" class="stack" action="<?= url("/c/{$ctx['slug']}/reindex") ?>"><?= csrf() ?>
  <h2>Files on disk</h2>
  <p>If you have added or changed Markdown files over FTP, or edited them in Obsidian, rebuild the index so links and search are up to date. The files for this world are in <code>data/worlds/<?= e($ctx['world_slug']) ?></code>.</p>
  <button class="second">Rebuild index</button>
</form>
</div>
