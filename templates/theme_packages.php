<nav class="path" aria-label="Path"><ol><li><a href="<?= url('/admin') ?>#theme">Administration</a></li></ol></nav>
<h1>Theme packages</h1>
<div class="theme-packages">
<p>A theme package can change more than the theme editor can. Once installed, it can be chosen for the site, for worlds and campaigns, and by anyone for themselves.</p>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" action="<?= url('/admin/themes') ?>" enctype="multipart/form-data" class="stack"><?= csrf() ?>
  <h2>Install a package</h2>
  <label>File <input type="file" name="file" accept=".zip,application/zip" required><small>A ZIP file of up to <?= $most ?> MB, with theme.css and the fonts and pictures it uses.</small></label>
  <label class="check"><input type="checkbox" name="replace" value="1"> <span>Replace it, if a theme with the same name is installed</span></label>
  <p>A package cannot run code or load anything from other sites. It can still hide or move what is on a page, so install only themes from someone you trust.</p>
  <button>Install package</button>
</form>
<section><h2>Installed</h2>
<?php if (!$packages): ?><p>No packages are installed.</p><?php endif ?>
<?php foreach ($packages as $id => $t): $u = $used["pack:$id"] ?? []; $by = []; foreach (['worlds' => 'world', 'campaigns' => 'campaign', 'users' => 'person'] as $k => $one) { if (isset($u[$k])) { $by[] = $u[$k] . ' ' . ($u[$k] === 1 ? $one : ['world' => 'worlds', 'campaign' => 'campaigns', 'person' => 'people'][$one]); } } if ($this->siteTheme() === "pack:$id") { array_unshift($by, 'the site'); } ?>
<article class="package"><h3><?= e($t['name']) ?></h3>
  <?php if ($t['about'] !== ''): ?><p><?= e($t['about']) ?></p><?php endif ?>
  <p><?= $t['author'] === '' ? '' : 'Made by ' . e($t['author']) . '. ' ?><?= $by ? 'Used by ' . e(implode(', ', $by)) . '.' : 'Not in use.' ?></p>
  <?php if ($t['warnings']): ?><ul><?php foreach ($t['warnings'] as $w): ?><li><?= e($w) ?></li><?php endforeach ?></ul><?php endif ?>
  <form method="post" action="<?= url("/admin/themes/$id/remove") ?>"><?= csrf() ?><button class="second">Remove <?= e($t['name']) ?></button><?php if ($by): ?> <small>Those who use it get the look they would have without it.</small><?php endif ?></form></article>
<?php endforeach ?></section>
<section><h2>Make a package</h2>
  <p>Download a ready-made theme, change it, and install it here. The <a href="https://github.com/skrapsan/DjevelLama/blob/main/docs/THEMES.md">guide</a> explains what a package can have.</p>
  <ul class="notes"><?php foreach (DjevelLama\Themes::ALL as $id => [$name]): ?><li><a href="<?= url("/admin/themes/example/$id") ?>"><?= e($name) ?></a></li><?php endforeach ?></ul>
  <p>If a theme makes a page impossible to use, add <code>?theme=none</code> to its address. This page never has a theme.</p></section>
</div>
