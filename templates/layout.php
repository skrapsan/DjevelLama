<?php use DjevelLama\Notes\Types; ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title) ?> | DjevelLama</title>
<link rel="icon" href="<?= url('/assets/icon.svg') ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= url('/assets/app.css') ?>">
<script src="<?= url('/assets/app.js') ?>" defer></script>
</head>
<body<?= $ctx ? ' class="has-rail"' : '' ?>>
<a class="skip" href="#main">Skip to content</a>
<header class="top">
  <a class="brand" href="<?= url('/') ?>">DjevelLama</a>
  <?php if ($ctx): ?>
  <form class="find" action="<?= url("/c/{$ctx['slug']}/search") ?>" role="search">
    <input type="search" name="q" value="<?= e($q ?? '') ?>" placeholder="Search this campaign" aria-label="Search this campaign">
  </form>
  <?php endif ?>
  <?php if ($user): ?>
  <nav aria-label="Account">
    <?php if ($user['is_admin']): ?><a href="<?= url('/admin') ?>">Administration</a><?php endif ?>
    <a href="<?= url('/account') ?>"><?= e($user['username']) ?></a>
    <form method="post" action="<?= url('/logout') ?>"><?= csrf() ?><button class="plain">Log out</button></form>
  </nav>
  <?php endif ?>
</header>
<?php if ($ctx): $c = $ctx; ?>
<nav class="rail" aria-label="Campaign">
  <a class="campaign" href="<?= url("/c/{$c['slug']}") ?>"><?= e($c['name']) ?></a>
  <p><?= e($c['world_name']) ?></p>
  <ul>
  <?php foreach (Types::ALL as $key => $t): ?>
    <li><a href="<?= url("/c/{$c['slug']}/type/$key") ?>"<?= ($type ?? $note['type'] ?? '') === $key ? ' aria-current="true"' : '' ?>><?= e($t[0]) ?></a></li>
  <?php endforeach ?>
  </ul>
  <?php if ($c['is_gm']): ?>
  <a href="<?= url("/c/{$c['slug']}/settings") ?>">Members and settings</a>
  <form class="viewas" method="post" action="<?= url("/c/{$c['slug']}/view-as") ?>"><?= csrf() ?>
    <?php if (isset($note['uid'])): ?><input type="hidden" name="back" value="/c/<?= e($c['slug']) ?>/note/<?= e($note['uid']) ?>"><?php endif ?>
    <label for="as">See the campaign as</label>
    <select id="as" name="as">
      <option value="">Yourself</option>
      <option value="0"<?= ($c['view_as_id'] ?? null) === 0 ? ' selected' : '' ?>>The whole party</option>
      <?php foreach ($c['players'] as $p): ?><option value="<?= (int) $p['id'] ?>"<?= ($c['view_as_id'] ?? null) === (int) $p['id'] ? ' selected' : '' ?>><?= e($p['username']) ?></option><?php endforeach ?>
    </select>
    <button>Switch</button>
  </form>
  <?php endif ?>
</nav>
<?php endif ?>
<main id="main">
<?php if ($ctx && $ctx['view_as'] !== null): ?>
  <form class="banner" method="post" action="<?= url("/c/{$ctx['slug']}/view-as") ?>"><?= csrf() ?>
    <?php if (isset($note['uid'])): ?><input type="hidden" name="back" value="/c/<?= e($ctx['slug']) ?>/note/<?= e($note['uid']) ?>"><?php endif ?>
    <span>You are seeing what <?= e($ctx['view_as']) ?> can see.</span> <button>Back to your own view</button>
  </form>
<?php endif ?>
<?php if ($flash): ?><p class="flash" role="status"><?= nl2br(e($flash)) ?></p><?php endif ?>
<?= $content ?>
</main>
</body>
</html>
