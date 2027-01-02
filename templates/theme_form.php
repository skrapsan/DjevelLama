<?php use DjevelLama\Themes;
// $action, $choice (an id, or null to follow others), $follow (what following is called, or null if that is not a choice), $follows (the theme one gets then), $about, $place (the campaign or world, or null)
$options = $follow === null ? [] : [['', $follow, 'Now ' . $this->theme($place, $follows)['name'], $follows]];
foreach (Themes::ALL as $id => [$name, $like]) { $options[] = [$id, $name, $like, $id]; }
foreach ($this->packages->all() as $id => $made) { $options[] = ["pack:$id", $made['name'], $made['about'], "pack:$id"]; }
foreach ($place === null ? [] : $this->themes->all($place) as $id => $made) { $options[] = ["own:$id", $made['name'], "Made for {$place['world_name']}", "own:$id"]; }
?>
<form method="post" class="stack" id="theme" action="<?= url($action) ?>" data-themes><?= csrf() ?>
  <h2>Theme</h2>
  <p><?= e($about) ?></p>
  <div class="themes" role="radiogroup" aria-label="Theme">
  <?php foreach ($options as [$value, $name, $like, $shows]): $look = $this->theme($place, $shows); $k = $look['colours']; ?><label class="swatch<?= $k === null ? ' swatch-' . e(Themes::valid($shows) ? $shows : Themes::PLAIN) : '' ?>"><input type="radio" name="theme" value="<?= e($value) ?>" data-css="<?= e($look['css']) ?>"<?= $value === ($choice ?? '') ? ' checked' : '' ?>>
    <?php if ($k === null): ?><span class="sample" aria-hidden="true"><i></i><b>Aa</b><u></u></span>
    <?php else: ?><svg class="sample" viewBox="0 0 88 61" preserveAspectRatio="none" aria-hidden="true"><path fill="<?= $k['page'] ?>" d="M0 0h88v61H0z"/><path fill="<?= $k['rail'] ?>" d="M0 0h18v61H0z"/><path fill="<?= $k['mark'] ?>" d="M18 0h3v61h-3z"/><path fill="<?= $k['heading'] ?>" d="M30 13h34v6H30z"/><path fill="<?= $k['ink'] ?>" d="M30 26h46v2H30zM30 32h40v2H30z"/><path fill="<?= $k['accent'] ?>" d="M30 42h28v10H30z"/></svg><?php endif ?>
    <span><strong><?= e($name) ?></strong> <?= e($like) ?></span></label>
  <?php endforeach ?></div>
  <button>Save theme</button>
  <?php if ($action === '/admin/theme'): ?><p><a href="<?= url('/admin/themes') ?>">Install or remove theme packages</a></p><?php endif ?>
</form>
