<?php use DjevelLama\Notes\Types; ?>
<h1>Template for <?= e(mb_strtolower(Types::plural($of))) ?></h1>
<?php if ($in['error']): ?><p class="error" role="alert"><?= e($in['error']) ?></p><?php endif ?>
<form method="post" class="stack editor" action="<?= url("/c/{$ctx['slug']}/templates/$of") ?>"
  data-names="<?= url("/c/{$ctx['slug']}/names") ?>" data-editor="<?= asset('editor.js') ?>" data-choice="<?= url('/visual-editor') ?>"<?= $user['visual_editor'] ? ' data-visual' : '' ?>><?= csrf() ?>
  <input type="hidden" name="hash" value="<?= e($in['hash']) ?>">
  <div class="field">
    <div class="bar"><label for="body">Text</label>
      <button type="button" class="second" data-wrap="hint" hidden>Make hint</button>
      <button type="button" class="second" data-wrap="secret" hidden>Make secret</button>
      <button type="button" class="second" data-visual-toggle aria-pressed="false" hidden>Visual editor</button></div>
    <p class="upload-status" role="status"></p>
    <textarea id="body" name="body" rows="22" spellcheck="true"><?= "\n" . e($in['body']) ?></textarea>
    <small>Write hints as <code>{{What is this place known for?}}</code>. A line with a hint is seen only in the editor. Replace the hint with your own words and the line shows up in the note. A heading with nothing but hints under it stays out of sight too.</small>
  </div>
  <label>Properties <textarea name="properties" rows="5" placeholder="Age: {{young, middle-aged or old}}"><?= "\n" . e($in['properties']) ?></textarea><small>One “Name: value” per line. Hints work here as well.</small></label>
  <label>Tags <input name="tags" value="<?= e($in['tags']) ?>"><small>Separate with commas. Every new note of this type gets these.</small></label>
  <div class="row"><button>Save template</button><?php if ($in['own']): ?> <button name="action" value="reset" class="second">Use the built-in template</button><?php endif ?> <a href="<?= url("/c/{$ctx['slug']}/templates") ?>">Cancel</a></div>
</form>
