<?php use DjevelLama\Themes;
// $action, $choice (an id, or null to follow others), $follow (what following is called, or null if that is not a choice), $follows (the theme one gets then), $about ?>
<form method="post" class="stack" id="theme" action="<?= url($action) ?>" data-themes><?= csrf() ?>
  <h2>Theme</h2>
  <p><?= e($about) ?></p>
  <div class="themes" role="radiogroup" aria-label="Theme">
  <?php if ($follow !== null): ?><label class="swatch swatch-<?= e($follows) ?>"><input type="radio" name="theme" value="" data-css="<?= e(Themes::css($follows)) ?>"<?= $choice === null ? ' checked' : '' ?>>
    <span class="sample" aria-hidden="true"><i></i><b>Aa</b><u></u></span><span><strong><?= e($follow) ?></strong> Now <?= e(Themes::ALL[$follows][0]) ?></span></label><?php endif ?>
  <?php foreach (Themes::ALL as $id => [$name, $like]): ?><label class="swatch swatch-<?= $id ?>"><input type="radio" name="theme" value="<?= $id ?>" data-css="<?= e(Themes::css($id)) ?>"<?= $choice === $id ? ' checked' : '' ?>>
    <span class="sample" aria-hidden="true"><i></i><b>Aa</b><u></u></span><span><strong><?= e($name) ?></strong> <?= e($like) ?></span></label>
  <?php endforeach ?></div>
  <button>Save theme</button>
</form>
