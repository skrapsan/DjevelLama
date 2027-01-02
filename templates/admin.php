<h1>Administration</h1>
<p>Administrators manage accounts, and see the name, world and game master of every campaign. They do not get to read campaigns they are not part of, so an administrator can safely be a player. <a href="<?= url('/admin/backups') ?>">Backups</a> of the whole site are the exception, since the files hold everything.</p>
<?php if ($waiting): ?>
<h2>Waiting for approval</h2>
<ul class="waiting">
<?php foreach ($waiting as $w): ?>
  <li><strong><?= e($w['username']) ?></strong> <?= e($w['email']) ?><?= $w['provider'] ? ', through ' . e(DjevelLama\Providers::NAMES[$w['provider']]) : '' ?>, asked <?= e((new DateTimeImmutable($w['created_at']))->format('j F Y')) ?>
    <?php if ($w['message'] !== ''): ?><blockquote><?= nl2br(e($w['message'])) ?></blockquote><?php else: ?><p class="quiet">Wrote nothing about themselves.</p><?php endif ?>
    <form method="post" class="row" action="<?= url("/admin/sign-up/{$w['id']}") ?>"><?= csrf() ?>
      <button name="action" value="approve" aria-label="Approve <?= e($w['username']) ?>">Approve</button> <button name="action" value="decline" class="second" aria-label="Decline <?= e($w['username']) ?>">Decline</button></form></li>
<?php endforeach ?>
</ul>
<h2>Accounts</h2>
<?php endif ?>
<div class="scroll"><table>
<thead><tr><th>User</th><th>Campaigns</th><th>Status</th><th>Actions</th></tr></thead>
<tbody>
<?php foreach ($users as $u): ?>
<tr>
  <td><?= face($u) ?> <?= e($u['username']) ?><?php if ($u['email']): ?><br><small><?= e($u['email']) ?></small><?php endif ?></td><td><?= (int) $u['campaigns'] ?></td>
  <td><?= $u['is_active'] ? ($u['is_admin'] ? 'Administrator' : 'Active') : 'Disabled' ?></td>
  <td><div class="actions">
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
    <?php if ($u['picture'] !== null): ?><form method="post" action="<?= url("/admin/users/{$u['id']}/picture") ?>"><?= csrf() ?><button class="second">Remove picture</button></form><?php endif ?>
  </div></td>
</tr>
<?php endforeach ?>
</tbody></table></div>
<section id="campaigns">
<h2>All campaigns</h2>
<?php if (!$campaigns): ?><p>There are no campaigns yet.</p><?php else: ?>
<div class="scroll"><table class="all-campaigns">
<thead><tr><th>Campaign</th><th>World</th><th>Game master</th><th>Your role</th></tr></thead>
<tbody>
<?php foreach ($campaigns as $c): ?>
<tr<?= $c['my_role'] === null ? ' class="not-mine"' : '' ?>><td><?php if ($c['my_role'] === null): ?><?= e($c['name']) ?><?php else: ?><a href="<?= url("/c/{$c['slug']}") ?>"><?= e($c['name']) ?></a><?php endif ?></td>
  <td><?= e($c['world_name']) ?></td><td><?= e($c['gms'] ?? 'None') ?></td><td><?= $c['my_role'] === null ? 'Not part of it' : e(DjevelLama\Controllers\Controller::ROLES[$c['my_role']]) ?></td></tr>
<?php endforeach ?>
</tbody></table></div>
<?php endif ?>
</section>
<div class="narrow">
<form method="post" action="<?= url('/admin/users') ?>" class="stack"><?= csrf() ?>
  <h2>Add an account</h2>
  <label>Username <input name="username" required autocomplete="off"></label>
  <label>Password <input name="password" type="password" minlength="10" required autocomplete="new-password"><small>At least 10 characters.</small></label>
  <button>Add account</button>
</form>
<?php [$action, $choice, $follow, $follows] = ['/admin/theme', $this->siteTheme(), null, ''];
$about = 'How the site looks, also before someone logs in. Worlds and campaigns can have their own, and everyone can choose one for themselves.'; $place = null; require __DIR__ . '/theme_form.php' ?>
<form method="post" action="<?= url('/admin/email') ?>" class="stack" id="email"><?= csrf() ?>
  <h2>Email</h2>
  <p><?php if ($from): ?>Email is on. Links in emails lead to <strong><?= e($siteUrl) ?></strong>.<?php else: ?>Email is off. Turn it on to let people add an email address and choose a new password when they forget theirs.<?php endif ?></p>
  <label>Send from <input name="from" type="email" value="<?= e($from ?: (str_contains($host, '.') ? "noreply@$host" : '')) ?>" required autocomplete="off"><small>Use an address at this site's own domain. Your web host may have to allow it first.</small></label>
  <label>Send a test to <input name="to" type="email" value="<?= e($user['email'] ?? '') ?>" required autocomplete="email"></label>
  <div class="row"><button><?= $from ? 'Save and send test' : 'Turn on and send test' ?></button><?php if ($from): ?> <button name="action" value="off" class="second" formnovalidate>Turn email off</button><?php endif ?></div>
</form>
<form method="post" action="<?= url('/admin/sign-up') ?>" class="stack" id="sign-up"><?= csrf() ?>
  <h2>Sign-up</h2>
  <?php if (!$from): ?><p>Turn on email first, and you can let people ask for an account without an invite.</p>
  <?php elseif ($signUp): ?><p>Anyone can ask for an account from the login page. You approve each one here. Administrators with an email address on their own account get an email about new requests.<?php if (!$user['email']): ?> You have none yet, so <a href="<?= url('/account') ?>#email">add your email address</a> to get them.<?php endif ?></p>
  <button name="action" value="off" class="second">Close sign-up</button>
  <?php else: ?><p>Sign-up is closed, so new people need an invite link, or an account added here. If you open it, anyone can ask for an account, and an administrator approves each one. Everyone with an account can create their own worlds.</p>
  <button name="action" value="on">Open sign-up</button><?php endif ?>

</form>
<section id="logins">
<h2>Login with Google and Discord</h2>
<?php if (!DjevelLama\Providers::possible()): ?><p>This needs the PHP extension <code>curl</code>. Ask your web host to turn it on.</p>
<?php else: ?><p>Get a client ID and a client secret from each service you want to use, and its button appears on the login page. The <a href="https://github.com/skrapsan/DjevelLama/blob/main/docs/LOGIN.md">guide</a> shows how. New people still need an invite, or your approval if sign-up is open.</p>
<p><strong>You have to do something first.</strong> Neither button works until you have registered this site with the service, which is free, and copied two keys from there to here.</p>
<?php $setUp = ['google' => ['https://console.cloud.google.com/auth/clients', 'Google Cloud console', 'https://support.google.com/cloud/answer/15549257', 'Google’s own article'],
    'discord' => ['https://discord.com/developers/applications', 'Discord developer portal', 'https://docs.discord.com/developers/topics/oauth2', 'Discord’s own article']];
foreach (DjevelLama\Providers::NAMES as $id => $name): [$portal, $portalName, $article, $articleName] = $setUp[$id]; ?>
<form method="post" action="<?= url("/admin/login/$id") ?>" class="stack"><?= csrf() ?>
  <h3><?= e($name) ?> is <?= $logins[$id] ? 'on' : 'off' ?></h3>
  <p>Register the site in the <a href="<?= $portal ?>" target="_blank" rel="noopener"><?= $portalName ?></a>. See the <a href="https://github.com/skrapsan/DjevelLama/blob/main/docs/LOGIN.md#<?= $id ?>" target="_blank" rel="noopener">steps for <?= $name ?></a>, or <a href="<?= $article ?>" target="_blank" rel="noopener"><?= $articleName ?></a>. All open in a new tab.</p>
  <label>Redirect address <input readonly value="<?= e(($logins[$id] ? $siteUrl : $here) . "/login/$id/back") ?>" data-select><small>Copy this to <?= e($name) ?> exactly as it is.</small></label>
  <label>Client ID <input name="client_id" value="<?= e($logins[$id]) ?>" maxlength="200" required autocomplete="off"></label>
  <label>Client secret <input name="client_secret" type="password" maxlength="200"<?= $logins[$id] ? '' : ' required' ?> autocomplete="new-password"><?php if ($logins[$id]): ?><small>Saved. Leave this empty to keep it.</small><?php endif ?></label>
  <div class="row"><button><?= $logins[$id] ? 'Save' : 'Turn on' ?></button><?php if ($logins[$id]): ?> <button name="action" value="off" class="second" formnovalidate>Turn off and delete the keys</button><?php endif ?></div>
</form>
<?php endforeach; endif ?>
</section>
<p class="quiet">PHP <?= e(PHP_VERSION) ?>, database <?= e($database) ?></p>
</div>
