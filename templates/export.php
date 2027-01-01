<?php $word = $ctx['is_library'] ? 'library' : ($ctx['is_world'] ? 'world' : 'campaign'); ?>
<h1>Export this <?= $word ?></h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" class="stack export" action="<?= url("/{$ctx['path']}/export") ?>"><?= csrf() ?>
  <fieldset><legend>What is it for?</legend>
    <label class="check"><input type="radio" name="kind" value="site" checked> <span>DjevelLama <small>To keep as a copy, or to move to another site. Importing it is not possible yet, but will come in a later version.</small></span></label>
    <label class="check"><input type="radio" name="kind" value="markdown"> <span>Other programs, as plain Markdown <small>For reading or for programs such as Obsidian. It cannot be imported here again.</small></span></label>
  </fieldset>
  <fieldset class="for-markdown"><legend>How much of the text?</legend>
    <label class="check"><input type="radio" name="see" value="all" checked> <span>Everything <small><?= $ctx['is_library'] ? 'Hidden parts are in boxes that say so.' : 'Hidden parts are in boxes that say so, and each note tells who can see it.' ?> Do not give it to players.</small></span></label>
    <?php if (!$ctx['is_library']): ?><label class="check"><input type="radio" name="see" value="<?= $ctx['is_world'] ? 'public' : 'party' ?>"> <span><?= $ctx['is_world'] ? 'Only what is revealed to everyone <small>The same as in the public wiki, whether it is on or not. Without comments, journal entries and real dates.</small>' : 'Only what the whole party knows <small>Safe to give to players. What is revealed only to some of them is left out. Pictures get new names, since file names can give something away.</small>' ?></span></label><?php endif ?>
  </fieldset>
  <?php if ($campaigns): ?><fieldset><legend>Campaigns</legend><?php foreach ($campaigns as $x): ?><label class="check"><input type="checkbox" name="campaigns[]" value="<?= e($x['slug']) ?>" checked> <span><?= e($x['name']) ?></span></label><?php endforeach ?>
    <small>Only campaigns you run are listed. Others in this world are not in the file.</small></fieldset><?php endif ?>
  <fieldset><legend>Include</legend><?php foreach ($parts as $k => [$label, $about, $on, $plain]): ?>
    <label class="check<?= $plain ? '' : ' for-site' ?>"><input type="checkbox" name="parts[]" value="<?= $k ?>"<?= $on ? ' checked' : '' ?>> <span><?= e($label) ?><?php if ($about): ?> <small><?= e($about) ?></small><?php endif ?></span></label><?php endforeach ?>
    <?php foreach ($libraries as $l): ?><label class="check"><input type="checkbox" name="libraries[]" value="<?= e($l['world_slug']) ?>" checked> <span>The rules library <?= e($l['name']) ?></span></label><?php endforeach ?>
    <?php if ($others): ?><small>You cannot edit <?= e(implode(', ', array_column($others, 'name'))) ?>, so only the name of the library is in the file for DjevelLama.</small><?php endif ?>
  </fieldset>
  <p><?= $ctx['is_library'] ? 'The trash is never in the file.' : 'Messages between players and game masters, a running fight, invites and the trash are never in the file.' ?></p>
  <button>Download</button>
</form>
