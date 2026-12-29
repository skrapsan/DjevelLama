<?php use DjevelLama\Controllers\Controller; ?>
<?php if ($user['is_admin'] && ($waiting = $this->signUps->waiting())): ?>
<p class="flash"><?= count($waiting) === 1 ? '<strong>' . e($waiting[0]['username']) . '</strong> asks' : count($waiting) . ' people ask' ?> for an account. <a href="<?= url('/admin') ?>">Approve or decline</a></p>
<?php endif ?>
<div class="head"><h1>Your campaigns</h1><a class="button" href="<?= url('/campaigns/new') ?>">New campaign</a></div>
<?php if ($askForEmail): ?><p class="quiet"><a href="<?= url('/account') ?>#email">Add your email address</a>, so you can choose a new password yourself if you forget yours.</p><?php endif ?>
<?php if (!$campaigns): ?>
<p>You are not in any campaigns yet. Create one to run a game, or open the invite link your game master sent you.</p>
<?php else: ?>
<ul class="campaigns">
<?php foreach ($campaigns as $c): ?>
  <li><a href="<?= url("/c/{$c['slug']}") ?>"><?= e($c['name']) ?></a>
  <span><?= e(Controller::ROLES[$c['role']]) ?> in <?= e($c['world_name']) ?></span>
  <?php if ($c['summary']): ?><p><?= e($c['summary']) ?></p><?php endif ?></li>
<?php endforeach ?>
</ul>
<?php endif ?>
