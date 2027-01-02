<?php use DjevelLama\{ThemeMaker, Themes}; $at = "/{$ctx['path']}"; $here = $ctx['is_world'] ? 'this world' : 'this campaign';
$select = function (string $name, string $label, array $options, string $now): void { ?>
<label><?= $label ?> <select name="<?= $name ?>"><?php foreach ($options as $k => $v): ?><option value="<?= e((string) $k) ?>"<?= (string) $k === $now ? ' selected' : '' ?>><?= e(is_array($v) ? $v[0] : $v) ?></option><?php endforeach ?></select></label>
<?php }; ?>
<nav class="path" aria-label="Path"><ol><li><a href="<?= url("$at/settings#own-themes") ?>"><?= $ctx['is_world'] ? 'Editors and settings' : 'Members and settings' ?></a></li></ol></nav>
<h1><?= $id === '' ? 'New theme' : e($made['name']) ?></h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if ($id === '' && !$error): ?><form class="row start-from"><label>Start from <select name="from"><?php foreach (Themes::ALL as $k => [$name]): ?><option value="<?= $k ?>"<?= $k === $from ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach ?></select></label><button class="second">Use its colours</button></form><?php endif ?>
<div class="theme-editor">
<form method="post" class="stack" enctype="multipart/form-data" action="<?= url($id === '' ? "$at/theme/new" : "$at/theme/edit/$id") ?>" data-shrink="2000" data-theme-editor="<?= url("$at/theme/preview") ?>" data-fonts="<?= asset('themes/fonts.css') ?>"><?= csrf() ?>
  <input type="hidden" name="hash" value="<?= e($made['hash'] ?? '') ?>">
  <label>Name <input name="name" value="<?= e($made['name']) ?>" maxlength="60" required></label>
  <fieldset><legend>Colours</legend>
    <table class="colours"><thead><tr><td></td><th scope="col">Light</th><th scope="col">Dark</th></tr></thead><tbody>
    <?php foreach (ThemeMaker::COLOURS as $k => $label): ?><tr><th scope="row"><?= $label ?></th><?php foreach (['light', 'dark'] as $mode): ?><td><input type="color" name="<?= "{$mode}[$k]" ?>" value="<?= $made[$mode][$k] ?>" aria-label="<?= "$label, $mode" ?>"></td><?php endforeach ?></tr>
    <?php endforeach ?></tbody></table>
    <p class="quiet">The rest is worked out from these. Text on buttons and in the sidebar becomes light or dark by itself, and the colours for hidden and revealed are kept clear.</p>
    <?php $select('mode', 'Show the theme', ThemeMaker::MODES, $made['mode']) ?></fieldset>
  <fieldset><legend>Fonts</legend><div class="stack"><?php $select('headings', 'Headings and names', ThemeMaker::FONTS, $made['headings']); $select('notes', 'Text of notes', ThemeMaker::FONTS, $made['notes']); $select('rest', 'Menus and forms', ThemeMaker::FONTS, $made['rest']); $select('size', 'Size of text', ThemeMaker::SIZES, $made['size']) ?></div></fieldset>
  <fieldset><legend>Background picture</legend><div class="stack">
    <label><?= $made['picture'] === '' ? 'Picture' : 'New picture' ?> <input type="file" name="image" accept="image/jpeg,image/png,image/webp"><small>JPEG, PNG or WebP. Everyone who sees the theme sees the picture.</small></label>
    <?php if ($made['picture'] !== ''): ?><label class="check"><input type="checkbox" name="remove" value="1"> Remove the picture</label><?php endif ?>
    <?php $select('shown', 'Show the picture', ThemeMaker::SHOWN, $made['shown']); $select('clear', 'How strong', ThemeMaker::CLEAR, $made['clear']) ?>
    <noscript><p>Without JavaScript, the picture can be up to 3 MB.</p></noscript></div></fieldset>
  <?php if ($decides && !$inUse): ?><label class="check"><input type="checkbox" name="use" value="1"<?= $id === '' ? ' checked' : '' ?>> Use it for <?= $here ?></label><?php endif ?>
  <div class="row"><button>Save theme</button> <a href="<?= url("$at/settings#own-themes") ?>">Cancel</a></div>
</form>
<div class="theme-preview">
  <div class="theme-warnings" role="status" data-warnings><?php if ($warnings): ?><p><strong>Hard to read</strong></p><ul><?php foreach ($warnings as $w): ?><li><?= e($w) ?></li><?php endforeach ?></ul><?php endif ?></div>
  <noscript><p>Save the theme to see what it looks like.</p></noscript>
  <?php foreach (['light' => 'Light', 'dark' => 'Dark'] as $mode => $label): ?><figure hidden data-look="<?= $mode ?>"<?= $picture === '' ? '' : ' data-picture="' . e($picture) . '"' ?>><figcaption><?= $label ?></figcaption>
    <div class="look look-<?= $mode ?>" inert><div class="look-rail"><strong><?= e($ctx['world_name']) ?></strong><span>Locations</span><em>The Salt Gate</em><span>Opponents</span></div>
      <div class="look-page"><h3>The Salt Gate</h3><p>A narrow gate in the sea wall, kept by <u>Captain Ysolde</u>. The lanterns here burn blue when the tide turns.</p>
        <blockquote>Nobody pays the toll twice.</blockquote>
        <p class="look-hidden"><b>Hidden</b> The captain is paid by smugglers.</p><p class="look-revealed"><b>Revealed</b> The gate closes at dusk.</p>
        <p><span class="look-button">Edit</span> <span class="look-box">A box</span> <mark>Now</mark> <small>Changed yesterday</small></p></div></div></figure><?php endforeach ?>
</div></div>
<?php if ($id !== ''): ?><details class="danger"><summary>Delete this theme</summary><form method="post" action="<?= url("$at/theme/edit/$id") ?>"><?= csrf() ?><input type="hidden" name="hash" value="<?= e($made['hash'] ?? '') ?>">
<p><?= $used ? 'It is used by ' . e(implode(', ', $used)) . ', which will look like the world or the site instead.' : 'Nothing uses it now.' ?></p><button name="action" value="delete">Delete theme</button></form></details><?php endif ?>
