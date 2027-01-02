<?php use DjevelLama\Controllers\Controller; ?>
<?php if ($user['is_admin'] && ($waiting = $this->signUps->waiting())): ?>
<p class="flash"><?= count($waiting) === 1 ? '<strong>' . e($waiting[0]['username']) . '</strong> asks' : count($waiting) . ' people ask' ?> for an account. <a href="<?= url('/admin') ?>">Approve or decline</a></p>
<?php endif ?>
<?php if ($user['is_admin'] && $this->settings->get('backup_error') !== ''): ?><p class="flash">The last scheduled backup failed. <a href="<?= url('/admin/backups') ?>">See what to do</a></p><?php endif ?>
<?php foreach ($offers as $o): $mine = array_filter([$o['comments'] ? ($o['comments'] == 1 ? 'a comment' : (int) $o['comments'] . ' comments') : '', $o['entries'] ? ($o['entries'] == 1 ? 'a journal entry' : (int) $o['entries'] . ' journal entries') : '']); ?>
<form method="post" class="flash offer" action="<?= url("/offers/{$o['slug']}") ?>"><?= csrf() ?>
  <p><strong><?= e($o['gms'] ?? 'Someone') ?></strong> has imported the campaign <strong><?= e($o['name']) ?></strong> in <?= e($o['world_name']) ?>, and asks you to join with the role <?= e(mb_strtolower(Controller::ROLES[$o['role']])) ?>.<?= $mine ? ' It has ' . implode(' and ', $mine) . ' in your name, which will be removed if you say no.' : '' ?></p>
  <div class="row"><button name="answer" value="join">Join</button> <button class="second" name="answer" value="no">No thanks</button></div>
</form>
<?php endforeach ?>
<?php if ($askForEmail): ?><p class="quiet"><a href="<?= url('/account') ?>#email">Add your email address</a>, so you can choose a new password yourself if you forget yours.</p><?php endif ?>
<div class="columns">
<section>
<div class="head"><h1>Your campaigns</h1><a class="button" href="<?= url('/campaigns/new') ?>">New campaign</a></div>
<?php if (!$campaigns && $archived): ?>
<p>All your campaigns are archived.</p>
<?php elseif (!$campaigns): ?>
<p>You are not in any campaigns yet. Create one to run a game, or open the invite link your game master sent you.</p>
<?php else: ?>
<ul class="cards"><?php foreach ($campaigns as $c): ?><?= card($c, "/c/{$c['slug']}", Controller::ROLES[$c['role']] . ' in ' . $c['world_name'], $c['summary']) ?><?php endforeach ?></ul>
<?php endif ?>
<?php if ($archived): ?><details class="archived"><summary>Archived campaigns (<?= count($archived) ?>)</summary>
<ul class="cards"><?php foreach ($archived as $c): ?><?= card($c, "/c/{$c['slug']}", Controller::ROLES[$c['role']] . ' in ' . $c['world_name'], $c['summary']) ?><?php endforeach ?></ul></details><?php endif ?>
</section>
<section>
<div class="head"><h2>Your worlds</h2><a class="button second" href="<?= url('/worlds/new') ?>">New world</a></div>
<?php if (!$worlds): ?>
<p>A world holds what several campaigns can share. You get one with your first campaign, or can start with the world itself.</p>
<?php else: ?>
<ul class="cards"><?php foreach ($worlds as $w): ?><?= card($w, "/w/{$w['slug']}", ((int) $w['owner_id'] === (int) $user['id'] ? 'Owner' : 'Editor, owned by ' . $w['owner']) . ', ' . ($w['notes'] == 1 ? 'one note' : (int) $w['notes'] . ' notes') . ' shared by its campaigns') ?><?php endforeach ?></ul>
<?php endif ?>
</section>
</div>
<section class="libraries">
<div class="head"><h2>Your rules libraries</h2><a class="button second" href="<?= url('/libraries/new') ?>">New library</a></div>
<?php if (!$libraries): ?>
<p>A library holds spells, items, opponents and other rules, apart from any world, so all your campaigns can use them.</p>
<?php else: ?>
<ul class="cards"><?php foreach ($libraries as $w): ?><?= card($w, "/w/{$w['slug']}", ((int) $w['owner_id'] === (int) $user['id'] ? 'Owner' : 'Editor, owned by ' . $w['owner']) . ', ' . ($w['notes'] == 1 ? 'one entry' : (int) $w['notes'] . ' entries')) ?><?php endforeach ?></ul>
<?php endif ?>
</section>
<p class="quiet"><a href="<?= url('/import') ?>">Import a world, campaign or library</a> from a file that DjevelLama exported.</p>
<?php if ($deleted): ?><p class="quiet"><a href="<?= url('/worlds/deleted') ?>">Deleted worlds and libraries</a> can be restored for a while. You have <?= $deleted === 1 ? 'one' : $deleted ?>.</p><?php endif ?>
<?php require __DIR__ . '/wikis.php' ?>
