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
<body class="paper">
<header class="paper-bar">
  <a href="<?= url($back) ?>">Back to the note</a> <button type="button" data-print hidden>Print</button>
  <?php if ($secrets): ?><p>Everything is printed, secrets included. For something to hand out, go back and choose <strong>See the campaign as</strong> first.</p><?php endif ?>
</header>
<main id="main"><?= $content ?></main>
</body>
</html>
