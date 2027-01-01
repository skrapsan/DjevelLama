<div class="narrow">
<h1>Import</h1>
<p>Choose a ZIP file that was exported “for DjevelLama”, here or on another site. Next you see what is in it, and nothing is imported until you say so. It always becomes a new world or a new library, and changes nothing you already have.</p>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" class="stack" enctype="multipart/form-data" action="<?= url('/import') ?>"><?= csrf() ?>
  <label>File <input type="file" name="file" accept=".zip,application/zip" required><small>This server accepts up to <?= $most ?> MB.</small></label>
  <button>Continue</button>
</form>
</div>
