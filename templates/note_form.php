<?php use DjevelLama\Notes\Types; ?>
<h1><?= $note ? 'Edit ' . e($note['title']) : 'New ' . e(Types::valid($in['type']) ? Types::singular($in['type']) : 'note') ?></h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if ($notice): ?><p class="flash"><?= e($notice) ?></p><?php endif ?>
<form method="post" class="stack editor" action="<?= url($note ? "/c/{$ctx['slug']}/note/{$note['uid']}/edit" : "/c/{$ctx['slug']}/new") ?>"
  data-names="<?= url("/c/{$ctx['slug']}/names") ?>" data-images="<?= url("/c/{$ctx['slug']}/images") ?>" data-max="<?= $maxBytes ?>" data-preview="<?= url("/c/{$ctx['slug']}/preview") ?>"<?php if (!$note): ?> data-starters="<?= e(json_encode(Types::starters())) ?>"<?php endif ?>><?= csrf() ?>
  <input type="hidden" name="hash" value="<?= e($in['hash']) ?>">
  <div class="row">
    <label class="grow">Title <input name="title" value="<?= e($in['title']) ?>" maxlength="150" required<?= $note ? '' : ' autofocus' ?>></label>
    <label>Type <select name="type"><?php foreach (Types::ALL as $k => $t): ?><option value="<?= $k ?>"<?= $k === $in['type'] ? ' selected' : '' ?>><?= e($t[0]) ?></option><?php endforeach ?></select></label>
    <?php if ($note && $note['campaign_id'] === null): ?><input type="hidden" name="scope" value="world"><?php else: ?>
    <label>Belongs to <select name="scope"><option value="world">The world, for all its campaigns</option><option value="campaign"<?= $in['scope'] === 'campaign' ? ' selected' : '' ?>>This campaign only</option></select></label>
    <?php endif ?>
  </div>
  <div class="field" data-only="map">
    <label>Map picture <select name="image"><option value="">None yet</option><?php foreach (array_unique([...array_filter([$in['image']], 'strlen'), ...$images]) as $i): ?><option<?= $i === $in['image'] ? ' selected' : '' ?>><?= e($i) ?></option><?php endforeach ?></select></label>
    <label class="button second" data-add-map hidden>Upload a picture<input type="file" accept="image/jpeg,image/png,image/gif,image/webp"></label>
    <p class="upload-status" role="status"></p>
    <small>Only used by maps. Upload it here or under <a href="<?= url("/c/{$ctx['slug']}/images") ?>">Images</a>. Save the note, and then add pins on the map itself.</small>
  </div>
  <label>Parent note <select name="parent"><option value="">None, keep it at the top level</option>
    <?php foreach ($parents as [$depth, $p]): ?><option value="<?= e($p['uid']) ?>"<?= $p['uid'] === $in['parent'] ? ' selected' : '' ?>><?= str_repeat('&nbsp;&nbsp;&nbsp;', $depth) . e($p['title']) ?></option><?php endforeach ?></select></label>
  <div class="field">
    <div class="bar"><label for="body">Text</label>
      <label class="button second" data-add-image hidden>Add image<input type="file" accept="image/jpeg,image/png,image/gif,image/webp" multiple></label>
      <button type="button" class="second" data-wrap="secret" hidden>Make secret</button>
      <button type="button" class="second" data-toggle-preview aria-pressed="false" hidden>Preview</button></div>
    <textarea id="body" name="body" rows="22" spellcheck="true"><?= "\n" . e($in['body']) ?></textarea>
    <div class="prose preview" hidden></div>
    <p class="upload-status" role="status"></p>
    <small>Markdown. Link with [[Note title]] or [[Note title|other words]]. Show a picture with ![[file.jpg]], or ![[file.jpg|300]] for a width. Text between <code>:::secret Title</code> and <code>:::</code> stays hidden until you reveal it.</small>
  </div>
  <label>Properties <textarea name="properties" rows="4" placeholder="Region: [[The Northern Reach]]"><?= "\n" . e($in['properties']) ?></textarea><small>One “Name: value” per line. Anyone who can see the note can see these.</small></label>
  <div class="row">
    <label class="grow">Tags <input name="tags" value="<?= e($in['tags']) ?>"><small>Separate with commas. Seen by anyone who can see the note.</small></label>
    <label class="grow">Other names <input name="aliases" value="<?= e($in['aliases']) ?>"><small>Links to these names also lead here. Only game masters see this list.</small></label>
  </div>
  <div class="row"><button>Save note</button> <a href="<?= url($note ? "/c/{$ctx['slug']}/note/{$note['uid']}" : "/c/{$ctx['slug']}") ?>">Cancel</a></div>
</form>
<?php if ($note): ?>
<details class="danger"><summary>Delete this note</summary>
<form method="post" action="<?= url("/c/{$ctx['slug']}/note/{$note['uid']}/delete") ?>"><?= csrf() ?>
<p>This removes the note<?= $note['campaign_id'] === null ? ' from every campaign in ' . e($ctx['world_name']) : '' ?> and moves any child notes up one level. The file is kept in the world's .trash folder on the server.</p>
<button>Delete note</button></form></details>
<?php endif ?>
