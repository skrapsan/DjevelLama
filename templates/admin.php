<h1>Administration</h1>
<p>Administrators manage accounts. They do not get to read campaigns they are not part of, so an administrator can safely be a player.</p>
<div class="scroll"><table>
<thead><tr><th>User</th><th>Campaigns</th><th>Status</th><th>Actions</th></tr></thead>
<tbody>
<?php foreach ($users as $u): ?>
<tr>
  <td><?= e($u['username']) ?></td><td><?= (int) $u['campaigns'] ?></td>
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
<p class="quiet">PHP <?= e(PHP_VERSION) ?>, database <?= e($database) ?></p>
</div>
