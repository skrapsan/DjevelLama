<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title === $wiki['world_name'] ? $title : "$title | {$wiki['world_name']}") ?></title>
<link rel="icon" href="<?= asset('icon.svg') ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= asset('app.css') ?>">
<?php if ($css = DjevelLama\Themes::css($theme)): ?><link rel="stylesheet" href="<?= e($css) ?>" data-theme><?php endif ?>
<script src="<?= asset('app.js') ?>" defer></script>
</head>
<body class="has-rail">
<a class="skip" href="#main">Skip to content</a>
<header class="top">
  <a class="brand" href="<?= url('/') ?>">DjevelLama</a>
  <form class="find" action="<?= url("/{$wiki['main_path']}/search") ?>" role="search">
    <input type="search" name="q" value="<?= e($q ?? '') ?>" placeholder="Search this wiki" aria-label="Search this wiki">
  </form>
  <nav aria-label="Account"><a href="<?= url('/wiki') ?>">Public worlds</a> <a href="<?= url('/') ?>"><?= $user ? 'Your campaigns' : 'Log in' ?></a></nav>
</header>
<nav class="rail" aria-label="Wiki">
  <?php if ($wiki['picture'] !== null): ?><?= cover($wiki) ?><?php endif ?>
  <a class="campaign" href="<?= url("/{$wiki['main_path']}") ?>"><?= e($wiki['world_name']) ?></a>
  <p><?= $wiki['id'] ? e($wiki['name']) : 'Public wiki' ?></p>
  <input type="checkbox" id="contents"><label for="contents">Contents</label>
  <div class="contents">
  <?php $navTree = $wiki['tree']; $here = $note['uid'] ?? ''; $treePath = $wiki['path']; $treeKey = $wiki['path']; $treeMoves = false; require __DIR__ . '/tree.php' ?>
  <?php if ($wiki['sections']): ?><p>Campaigns</p><ul><?php foreach ($wiki['sections'] as $s): ?><li><a href="<?= url("/{$wiki['main_path']}/c/{$s['slug']}") ?>"<?= $s['slug'] === $wiki['slug'] ? ' aria-current="true"' : '' ?>><?= e($s['name']) ?></a></li><?php endforeach ?></ul><?php endif ?>
  </div>
  <?php if ($wiki['has_calendar']): ?><a href="<?= url("/{$wiki['path']}/timeline") ?>"<?= isset($years) ? ' aria-current="page"' : '' ?>>Timeline</a><?php endif ?>
</nav>
<main id="main">
<?php if ($wiki['is_preview']): ?><p class="banner">This wiki is off. Only game masters and editors of <?= e($wiki['world_name']) ?> can open this preview, and campaigns you do not run are left out.</p><?php endif ?>
<?= $content ?>
</main>
</body>
</html>
