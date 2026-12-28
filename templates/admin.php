<h1>Administration</h1>
<p>Administrators manage accounts. They do not get to read campaigns they are not part of, so an administrator can safely be a player.</p>
<div class="scroll"><table>
<thead><tr><th>User</th><th>Campaigns</th><th>Status</th><th>Actions</th></tr></thead>
<tbody>
<?php foreach ($users as $u): ?>
<tr>
  <td><?= e($u['username']) ?><?php if ($u['email']): ?><br><small><?= e($u['email']) ?></small><?php endif ?></td><td><?= (int) $u['campaigns'] ?></td>
  <td><?= $u['is_active'] ? ($u['is_admin'] ? 'Administrator' : 'Active') : 'Disabled' ?></td>
  <td class="actions">
    <?php if ($u['id'] !== $user['id']): ?>
    <form method="post" action="<?= url("/admin/users/{$u['id']}") ?>"><?= csrf() ?>
      <button name="action" value="toggle_active" class="second"><?= $u['is_active'] ? 'Disable' : 'Enable' ?></button>
      <button name="action" value="toggle_admin" class="second"><?= $u['is_admin'] ? 'Remove administrator' : 'Make administrator' ?></button>
    </form>
    <details><summary>Set password</summary>
      <form method="post" action="<?= url("/admin/users/{$u['id']}") ?>"><?= csrf() ?>
        <input name="password" type="password" minlength="10" required autocomplete="new-password" aria-label="New password for <?= e($u['username']) ?>">
        <button name="action" value="password">Set password</button>
      </form></details>
    <?php endif ?>
  </td>
</tr>
<?php endforeach ?>
</tbody></table></div>
<div class="narrow">
<form method="post" action="<?= url('/admin/users') ?>" class="stack"><?= csrf() ?>
  <h2>Add an account</h2>
  <label>Username <input name="username" required autocomplete="off"></label>
  <label>Password <input name="password" type="password" minlength="10" required autocomplete="new-password"><small>At least 10 characters.</small></label>
  <button>Add account</button>
</form>
<form method="post" action="<?= url('/admin/email') ?>" class="stack" id="email"><?= csrf() ?>
  <h2>Email</h2>
  <p><?php if ($from): ?>Email is on. Links in emails lead to <strong><?= e($siteUrl) ?></strong>.<?php else: ?>Email is off. Turn it on to let people add an email address and choose a new password when they forget theirs.<?php endif ?></p>
  <label>Send from <input name="from" type="email" value="<?= e($from ?: (str_contains($host, '.') ? "noreply@$host" : '')) ?>" required autocomplete="off"><small>Use an address at this site's own domain. Your web host may have to allow it first.</small></label>
  <label>Send a test to <input name="to" type="email" value="<?= e($user['email'] ?? '') ?>" required autocomplete="email"></label>
  <div class="row"><button><?= $from ? 'Save and send test' : 'Turn on and send test' ?></button><?php if ($from): ?> <button name="action" value="off" class="second" formnovalidate>Turn email off</button><?php endif ?></div>
</form>
<p class="quiet">PHP <?= e(PHP_VERSION) ?>, database <?= e($database) ?></p>
</div>
