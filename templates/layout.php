<?php use DjevelLama\Notes\Types; ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title) ?> | DjevelLama</title>
<link rel="icon" href="<?= asset('icon.svg') ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= asset('app.css') ?>">
<?php if ($css = DjevelLama\Themes::css($theme)): ?><link rel="stylesheet" href="<?= e($css) ?>" data-theme><?php endif ?>
<script src="<?= asset('app.js') ?>" defer></script>
</head>
<body<?= $ctx ? ' class="has-rail"' : '' ?>>
<a class="skip" href="#main">Skip to content</a>
<header class="top">
  <a class="brand" href="<?= url('/') ?>">DjevelLama</a>
  <?php if ($ctx): $home = $ctx['campaign'] ?? $ctx; ?>
  <form class="find" action="<?= url("/{$home['path']}/search") ?>" role="search">
    <input type="search" name="q" value="<?= e($q ?? '') ?>" placeholder="<?= $w = $home['is_library'] ? 'Search this library' : ($home['is_world'] ? 'Search this world' : 'Search this campaign') ?>" aria-label="<?= $w ?>">
  </form>
  <?php endif ?>
  <?php if ($user): ?>
  <nav aria-label="Account">
    <?php if ($user['is_admin']): $waiting = count($this->signUps->waiting()); ?><a href="<?= url('/admin') ?>">Administration<?= $waiting ? " ($waiting waiting)" : '' ?></a><?php endif ?>
    <a class="me" href="<?= url('/account') ?>"><?= face($user) ?> <?= e($user['username']) ?></a>
    <form method="post" action="<?= url('/logout') ?>"><?= csrf() ?><button class="plain">Log out</button></form>
  </nav>
  <?php elseif (isset($wikis) && $title !== 'Log in'): ?>
  <nav aria-label="Account"><a href="<?= url('/login') ?>">Log in</a></nav>
  <?php endif ?>
</header>
<?php // While a library is read in a campaign, the sidebar is still that of the campaign.
if ($ctx): $c = $home; $own = $c === $ctx; ?>
<nav class="rail" aria-label="<?= $c['is_library'] ? 'Library' : ($c['is_world'] ? 'World' : 'Campaign') ?>">
  <?php if ($c['picture'] !== null): ?><?= cover($c) ?><?php endif ?>
  <a class="campaign" href="<?= url("/{$c['path']}") ?>"><?= e($c['name']) ?></a>
  <p><?php if ($c['is_world']): ?><?= $c['is_library'] ? 'Rules library' : 'World' ?><?php elseif ($c['edits_world'] && $c['is_gm']): ?><a href="<?= url("/w/{$c['world_slug']}") ?>"><?= e($c['world_name']) ?></a><?php else: ?><?= e($c['world_name']) ?><?php endif ?></p>
  <input type="checkbox" id="contents"><label for="contents">Contents</label>
  <div class="contents">
  <form class="switch" method="post" action="<?= url('/navigation') ?>" aria-label="Arrange notes"><?= csrf() ?>
    <input type="hidden" name="back" value="<?= e(substr($_SERVER['REQUEST_URI'], strlen(self::$base))) ?>">
    <button name="mode" value="tree" aria-pressed="<?= $user['nav_mode'] === 'tree' ? 'true' : 'false' ?>">Tree</button>
    <button name="mode" value="type" aria-pressed="<?= $user['nav_mode'] === 'type' ? 'true' : 'false' ?>">By type</button>
  </form>
  <?php if ($user['nav_mode'] === 'type'): ?>
  <ul>
  <?php foreach (Types::ALL as $key => $t): ?>
    <li><a href="<?= url("/{$c['path']}/type/$key") ?>"<?= $own && ($type ?? $note['type'] ?? '') === $key ? ' aria-current="true"' : '' ?>><?= icon($key) ?> <?= e($t[0]) ?></a></li>
  <?php endforeach ?>
  </ul>
  <?php else:
    $navTree = ($own ? $tree ?? null : null) ?? $this->notes->tree($c, $c['viewer']);
    $here = $own ? $note['uid'] ?? '' : '';
    [$treePath, $treeKey, $treeMoves] = [$c['path'], $c['is_world'] ? $c['path'] : $c['slug'], $c['can_edit']];
    require __DIR__ . '/tree.php';
  endif ?>
  <?php if ($c['can_edit']): ?><a class="add" href="<?= url("/{$c['path']}/new") ?>">New note</a><?php endif ?>
  </div>
  <a href="<?= url("/{$c['path']}/timeline") ?>"<?= $title === 'Timeline' && isset($years) ? ' aria-current="page"' : '' ?>>Timeline</a>
  <?php if (!$c['is_world']): ?><a href="<?= url("/{$c['path']}/journal") ?>"<?= isset($onJournal) ? ' aria-current="page"' : '' ?>>Journal</a>
  <?php if (($c['is_gm'] && $c['view_as'] === null) || $c['role'] === 'player'): ?><a href="<?= url("/{$c['path']}/messages") ?>"<?= isset($onMessages) ? ' aria-current="page"' : '' ?>>Messages<?= $c['unread'] ? ", {$c['unread']} new" : '' ?></a><?php endif; endif ?>
  <?php if (!$c['is_world'] && ($c['is_gm'] || $c['fight_round'])): ?><a href="<?= url("/{$c['path']}/fight") ?>"<?= isset($onFight) ? ' aria-current="page"' : '' ?>>Initiative<?= $c['fight_round'] && $c['viewer']->seesAll ? ", round {$c['fight_round']}" : '' ?></a><?php endif ?>
  <?php foreach ($c['libraries'] as $l): if ($l['viewer']->seesAny()): ?><a href="<?= url("/{$l['path']}") ?>"<?= $l['path'] === $ctx['path'] ? ' aria-current="true"' : '' ?>><?= icon('knowledge') ?> <?= e($l['name']) ?></a><?php endif; endforeach ?>
  <?php if ($c['is_gm']): ?>
  <?php if (!$c['is_library'] && $c['can_edit']): ?><a href="<?= url("/{$c['path']}/tables") ?>"<?= isset($onTables) ? ' aria-current="page"' : '' ?>>Randomizer</a><?php endif ?>
  <a href="<?= url("/{$c['path']}/images") ?>">Images</a>
  <a href="<?= url("/{$c['path']}/trash") ?>"<?= $title === 'Trash' && isset($items) ? ' aria-current="page"' : '' ?>>Trash</a>
  <a href="<?= url("/{$c['path']}/settings") ?>"><?= $c['is_world'] ? 'Editors and settings' : 'Members and settings' ?></a>
  <?php if (!$c['is_world']): ?>
  <form class="viewas" method="post" action="<?= url("/{$c['path']}/view-as") ?>"><?= csrf() ?>
    <?php if (isset($note['uid'])): ?><input type="hidden" name="back" value="/<?= e($ctx['path']) ?>/note/<?= e($note['uid']) ?>"><?php endif ?>
    <label for="as">See the campaign as</label>
    <select id="as" name="as">
      <option value="">Yourself</option>
      <option value="0"<?= ($c['view_as_id'] ?? null) === 0 ? ' selected' : '' ?>>The whole party</option>
      <?php foreach ($c['players'] as $p): ?><option value="<?= (int) $p['id'] ?>"<?= ($c['view_as_id'] ?? null) === (int) $p['id'] ? ' selected' : '' ?>><?= e($p['username']) ?></option><?php endforeach ?>
    </select>
    <button>Switch</button>
  </form>
  <?php endif ?>
  <?php endif ?>
</nav>
<?php endif ?>
<main id="main">
<?php if ($ctx && $ctx['view_as'] !== null): ?>
  <form class="banner" method="post" action="<?= url("/{$home['path']}/view-as") ?>"><?= csrf() ?>
    <?php if (isset($note['uid'])): ?><input type="hidden" name="back" value="/<?= e($ctx['path']) ?>/note/<?= e($note['uid']) ?>"><?php endif ?>
    <span>You are seeing what <?= e($ctx['view_as']) ?> can see.</span> <button>Back to your own view</button>
  </form>
<?php endif ?>
<?php if ($flash): ?><p class="flash" role="status"><?= nl2br(e($flash)) ?></p><?php endif ?>
<?= $content ?>
</main>
<?php if ($user && isset($this->todo)): ?>
<details class="todo"<?= $user['todo_open'] ? ' open' : '' ?>><?php $this->todoPanel($ctx ? $home : null) ?></details>
<?php endif ?>
</body>
</html>
