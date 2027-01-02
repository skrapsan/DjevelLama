<?php use DjevelLama\Notes\Journal; $at = "/{$ctx['path']}/journal"; ?>
<h1><?= e($title) ?></h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" class="stack editor" action="<?= url($entry ? "$at/{$entry['uid']}/edit" : "$at/new") ?>"
  data-names="<?= url("$at/names") ?>" data-editor="<?= asset('editor.js') ?>" data-choice="<?= url('/visual-editor') ?>"<?= $user['visual_editor'] ? ' data-visual' : '' ?>><?= csrf() ?>
  <input type="hidden" name="hash" value="<?= e($in['hash']) ?>">
  <label>Title <input name="title" value="<?= e($in['title']) ?>" maxlength="150" required<?= $entry ? '' : ' autofocus' ?>></label>
  <div class="field">
    <div class="bar"><label for="body">Text</label> <button type="button" class="second" data-visual-toggle aria-pressed="false" hidden>Visual editor</button></div>
    <p class="upload-status" role="status"></p>
    <textarea id="body" name="body" rows="18" spellcheck="true"><?= "\n" . e($in['body']) ?></textarea>
    <small>Markdown. Link to a note you know with [[Note title]].</small>
  </div>
  <fieldset class="readers"><legend>Who can read it</legend><?php foreach (Journal::READERS as $k => $label): ?><label class="check"><input type="radio" name="readers" value="<?= $k ?>" required<?= $k === $in['readers'] ? ' checked' : '' ?>> <?= e($label) ?></label><?php endforeach ?>
  <small>DjevelLama never shows an entry for only you to game masters or administrators. Still, someone who runs the web server could open the file it is stored in, and a backup of the whole site, which administrators can download, holds it too.</small></fieldset>
  <div class="row"><button>Save entry</button> <a href="<?= url($entry ? "$at/{$entry['uid']}" : $at) ?>">Cancel</a></div>
</form>
<?php if ($entry): ?><details class="danger"><summary>Delete this entry</summary><form method="post" action="<?= url("$at/{$entry['uid']}/delete") ?>"><?= csrf() ?>
<p>This cannot be undone. Entries do not go to the trash, since game masters can open that.</p><button>Delete entry</button></form></details><?php endif ?>
