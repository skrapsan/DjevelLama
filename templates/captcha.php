<?php /** The bot check, for use inside a form. */ ?>
  <altcha-widget challenge="<?= url('/captcha') ?>" name="altcha" auto="onfocus"></altcha-widget>
  <noscript><p>This form needs JavaScript. You can also ask the administrator of this site for help.</p></noscript>
  <link rel="stylesheet" href="<?= asset('altcha-3.9.2/altcha.css') ?>">
  <script type="module" src="<?= asset('captcha.js') ?>"></script>
