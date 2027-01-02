<?php use DjevelLama\Notes\Types; ?>
<h1><?= $note ? 'Edit ' . e($note['title']) : 'New ' . e(Types::valid($in['type']) ? Types::singular($in['type']) : 'note') ?></h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if ($notice): ?><p class="flash"><?= e($notice) ?></p><?php endif ?>
<form method="post" class="stack editor" action="<?= url($note ? "/{$ctx['path']}/note/{$note['uid']}/edit" : "/{$ctx['path']}/new") ?>"
  data-names="<?= url("/{$ctx['path']}/names") ?>" data-images="<?= url("/{$ctx['path']}/images") ?>" data-max="<?= $maxBytes ?>" data-preview="<?= url("/{$ctx['path']}/preview") ?>" data-editor="<?= asset('editor.js') ?>" data-choice="<?= url('/visual-editor') ?>"<?= $user['visual_editor'] ? ' data-visual' : '' ?><?php if (!$note): ?> data-starters="<?= e(json_encode($starters)) ?>"<?php endif ?>><?= csrf() ?>
  <input type="hidden" name="hash" value="<?= e($in['hash']) ?>">
  <div class="row">
    <label class="grow">Title <input name="title" value="<?= e($in['title']) ?>" maxlength="150" required<?= $note ? '' : ' autofocus' ?>></label>
    <label>Type <select name="type"><?php foreach (Types::ALL as $k => $t): ?><option value="<?= $k ?>"<?= $k === $in['type'] ? ' selected' : '' ?>><?= e($t[0]) ?></option><?php endforeach ?></select></label>
    <?php if ($ctx['is_world'] || ($note && $note['campaign_id'] === null)): ?><input type="hidden" name="scope" value="world"><?php else: ?>
    <label>Belongs to <select name="scope"><option value="world">The world, for all its campaigns</option><option value="campaign"<?= $in['scope'] === 'campaign' ? ' selected' : '' ?>>This campaign only</option></select></label>
    <?php endif ?>
  </div>
  <label>Other names <input name="aliases" value="<?= e($in['aliases']) ?>" placeholder="The Old Keep, Castle Black"><small>Nicknames, titles or short forms, with a comma between each. A name cannot contain a comma itself. Links to these names, such as [[The Old Keep]], also lead here. Only game masters see this list.</small></label>
  <div class="field" data-only="map">
    <label>Map picture <select name="image"><option value="">None yet</option><?php foreach (array_unique([...array_filter([$in['image']], 'strlen'), ...$images]) as $i): ?><option<?= $i === $in['image'] ? ' selected' : '' ?>><?= e($i) ?></option><?php endforeach ?></select></label>
    <label class="button second" data-add-map hidden>Upload a picture<input type="file" accept="image/jpeg,image/png,image/gif,image/webp"></label>
    <p class="upload-status" role="status"></p>
    <small>Only used by maps. Upload it here or under <a href="<?= url("/{$ctx['path']}/images") ?>">Images</a>. Save the note, and then add pins on the map itself.</small>
    <small>Need a map? Make one with <a href="https://watabou.itch.io/" target="_blank" rel="noopener">watabou's free map generators</a> (opens in a new tab), save it as a PNG picture and upload it here.</small>
  </div>
  <fieldset class="foe-rows" data-only="encounter"><legend>Opponents</legend>
    <?php foreach ([...$in['opponents'], ...array_fill(0, 3, ['note' => '', 'count' => ''])] as $o): ?><div class="foe-row"><label>Count <input type="number" name="foe_count[]" value="<?= e($o['count']) ?>" min="1" max="999" placeholder="1"></label>
    <label>Name <input name="foe[]" value="<?= e($o['note']) ?>" maxlength="150" list="foes" autocomplete="off"></label></div>
    <?php endforeach ?><datalist id="foes"></datalist>
    <small>Only used by encounters, and only seen by game masters. Write the title of an opponent<?= $ctx['libraries'] ? ', also one from your rules libraries' : '' ?>. Empty a name to remove it. Their statistics are added up in the encounter.</small>
  </fieldset>
  <?php $dateOpen = in_array($in['type'], ['event', 'session'], true) || $in['first_day'] . $in['first_month'] . $in['first_year'] !== '' || $lostCalendar; ?>
  <details class="date-fields"<?= $dateOpen ? ' open' : '' ?><?php if ($today): ?> data-today="<?= e(json_encode(array_filter($today, 'strlen'))) ?>"<?php endif ?>><summary>Date</summary>
    <?php if ($lostCalendar): ?><p>This note has a date in a calendar that was deleted or cannot be read. It is kept unless you write a new one.</p><?php endif ?>
    <?php if (!$calendars): ?><p>To give notes a date in the game world, first <a href="<?= url("/{$ctx['path']}/new?type=calendar") ?>">create a calendar</a>.</p>
    <?php else: foreach (['first' => 'First day', 'last' => 'Last day'] as $w => $label): ?>
    <fieldset><legend><?= $label ?></legend>
      <input name="<?= $w ?>_day" value="<?= e($in["{$w}_day"]) ?>" inputmode="numeric" size="3" placeholder="Day" aria-label="Day">
      <select name="<?= $w ?>_month" aria-label="Month"><option value="">Month</option><?php foreach ($calendars as $uid => $k): if (count($calendars) > 1): ?><optgroup label="<?= e($k['note']['title']) ?>"><?php endif; foreach ($k['calendar']->months as $i => $m): $v = "$uid:" . ($i + 1); ?><option value="<?= e($v) ?>"<?= $v === $in["{$w}_month"] ? ' selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach; if (count($calendars) > 1): ?></optgroup><?php endif; endforeach ?></select>
      <input name="<?= $w ?>_year" value="<?= e($in["{$w}_year"]) ?>" inputmode="text" size="6" placeholder="Year" aria-label="Year">
      <?php if ($w === 'last'): ?><small>Leave empty if it is over in one day. The month and year can be left out if they are the same.</small><?php endif ?></fieldset>
    <?php endforeach ?>
    <label class="check" data-not="session"><input type="checkbox" name="yearly" value="1"<?= $in['yearly'] !== '' ? ' checked' : '' ?>> Repeats every year</label>
    <?php if (!$ctx['is_world']): ?><label class="check" data-only="session"><input type="checkbox" name="move_today" value="1"<?= ($in['move_today'] ?? '') !== '' ? ' checked' : '' ?>> Move the campaign's current date to the last day of this session</label><?php endif ?>
    <?php endif ?>
    <label data-only="session">Date you played <input type="date" name="played" value="<?= e($in['played']) ?>"></label>
  </details>
  <label>Parent note <select name="parent"><option value="">None, keep it at the top level</option>
    <?php foreach ($parents as [$depth, $p]): ?><option value="<?= e($p['uid']) ?>"<?= $p['uid'] === $in['parent'] ? ' selected' : '' ?>><?= str_repeat('&nbsp;&nbsp;&nbsp;', $depth) . e($p['title']) ?></option><?php endforeach ?></select></label>
  <div class="field">
    <div class="bar"><label for="body">Text</label>
      <label class="button second" data-add-image hidden>Add image<input type="file" accept="image/jpeg,image/png,image/gif,image/webp" multiple></label>
      <span class="placement" role="group" aria-label="Picture placement" hidden><button type="button" class="second" data-place="left">Left</button><button type="button" class="second" data-place="center">Centre</button><button type="button" class="second" data-place="right">Right</button></span>
      <button type="button" class="second" data-wrap="secret" hidden>Add a secret</button>
      <button type="button" class="second" data-toggle-preview aria-pressed="false" hidden>Preview</button>
      <button type="button" class="second" data-visual-toggle aria-pressed="false" hidden>Visual editor</button></div>
    <textarea id="body" name="body" rows="22" spellcheck="true"><?= "\n" . e($in['body']) ?></textarea>
    <div class="prose preview" hidden></div>
    <p class="upload-status" role="status"></p>
    <small data-markdown-help>Markdown. Link with [[Note title]] or [[Note title|other words]]. Show a picture with ![[file.jpg]], or ![[file.jpg|300]] for a width. Add <code>|left</code>, <code>|right</code> or <code>|center</code> to place it, with the text around it. Text between <code>:::secret Title</code> and <code>:::</code> stays hidden until you reveal it. A box starts with <code>&gt; [!note] Title</code>, or read-aloud, rules or warning in place of note. Lines with <code>{{hints}}</code> are seen only here.<?php if (!$note): ?> <a href="<?= url("/{$ctx['path']}/templates") ?>">Change what new notes start with</a>.<?php endif ?></small>
    <small data-visual-help hidden>Type <code>[[</code> to link to a note, and click a link to change it. Lines with <code>{{hints}}</code> are seen only here. The note is still saved as Markdown.</small>
  </div>
  <?php foreach ($fieldsets as $f): $on = $f['type'] === $in['type']; ?>
  <fieldset class="fields" data-fields="<?= $f['type'] ?>"<?= $on ? '' : ' hidden disabled' ?>><legend><?= e($f['name']) ?></legend>
    <?php foreach ([...$f['groups'], ...($f['left'] ? [['name' => 'Not fields in this set', 'open' => null, 'fields' => $f['left']]] : [])] as $g): ?>
    <div class="group" role="group" aria-label="<?= e($g['name']) ?>"><h3><?= e($g['name']) ?></h3> <small><?= $g['open'] === null ? 'Only game masters see these. Empty one to remove it.' : ($g['open'] ? 'Seen by everyone who can see the note.' : 'Hidden until you reveal it.') ?></small>
      <div class="inputs"><?php foreach ($g['fields'] as $k => $v): ?><label><?= e($k) ?> <input name="stats[<?= e($f['system']) ?>][<?= e(rawurlencode((string) $k)) ?>]" value="<?= e($v) ?>"></label><?php endforeach ?></div></div>
    <?php endforeach ?>
  </fieldset>
  <?php endforeach ?>
  <label>Properties <textarea name="properties" rows="4" placeholder="Region: [[The Northern Reach]]"><?= "\n" . e($in['properties']) ?></textarea><small>One “Name: value” per line. Anyone who can see the note can see these.</small></label>
  <?php $tagTypes = array_keys(Types::ALL); $about = 'Separate with commas. Seen by anyone who can see the note.'; require __DIR__ . '/tag_field.php' ?>
  <div class="row"><button>Save note</button> <a href="<?= url($note ? "/{$ctx['path']}/note/{$note['uid']}" : "/{$ctx['path']}") ?>">Cancel</a></div>
</form>
<?php if ($note): ?>
<details class="danger"><summary>Delete this note</summary>
<form method="post" action="<?= url("/{$ctx['path']}/note/{$note['uid']}/delete") ?>"><?= csrf() ?>
<p>This removes the note<?= $note['campaign_id'] === null ? ' from every campaign in ' . e($ctx['world_name']) : '' ?> and moves any child notes up one level. The file is kept in the world's .trash folder on the server.</p>
<button>Delete note</button></form></details>
<?php endif ?>
