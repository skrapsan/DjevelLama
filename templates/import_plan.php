<?php $word = $plan['kind'] === 'library' ? 'library' : 'world'; $n = fn (int $k, string $one, string $many): string => $k === 1 ? "1 $one" : number_format($k) . " $many"; ?>
<div class="narrow">
<h1>Import <?= e($plan['name']) ?></h1>
<p>The file has <?= $n($plan['counts']['notes'], 'note', 'notes') ?><?= $plan['counts']['versions'] ? ', ' . $n($plan['counts']['versions'], 'earlier version', 'earlier versions') . ' of them' : '' ?> and <?= $n($plan['counts']['pictures'], 'picture', 'pictures') ?><?= $plan['made'] ? ', and was made ' . when($plan['made']) : '' ?>.</p>
<?php if ($plan['campaigns']): ?><p><?= count($plan['campaigns']) === 1 ? 'Its campaign is' : 'Its campaigns are' ?> <strong><?= e(implode(', ', $plan['campaigns'])) ?></strong>. You become the game master.</p><?php endif ?>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" class="stack" action="<?= url("/import/$id") ?>"><?= csrf() ?>
  <label>Name of the new <?= $word ?> <input name="name" value="<?= e(DjevelLama\App::post('name') ?: $plan['name']) ?>" maxlength="120" required></label>
  <?php if ($plan['people']): ?><fieldset class="matches"><legend>Who is who?</legend>
    <p>Write the username each person has on this site. They become members at once, and what was revealed to them is kept. If a box is empty, that person is left out, with their comments and journal entries.</p>
    <?php foreach ($plan['people'] as $i => $p): $what = array_filter([...$p['roles'], $p['roles'] ? '' : 'No longer in the campaign', $p['comments'] ? $n($p['comments'], 'comment', 'comments') : '', $p['entries'] ? $n($p['entries'], 'journal entry', 'journal entries') : '']); ?>
    <label><?= e($p['name']) ?> <input name="people[<?= $i ?>]" list="known" maxlength="40" autocomplete="off" value="<?= e(is_array($_POST['people'] ?? null) ? (is_string($_POST['people'][$i] ?? null) ? $_POST['people'][$i] : '') : (mb_strtolower($p['name']) === mb_strtolower($user['username']) ? $user['username'] : '')) ?>"><small><?= e(implode(', ', $what)) ?></small></label>
    <?php endforeach ?><datalist id="known"><?php foreach ($known as $k): ?><option value="<?= e($k) ?>"><?php endforeach ?></datalist>
    <small>You can also invite people afterwards, but then what was revealed to one person alone has to be revealed again.</small></fieldset><?php endif ?>
  <?php foreach ($plan['libraries'] as $folder => $l): $chosen = $_POST['libraries'][$folder] ?? null; $same = array_find($usable, fn ($u) => $u['slug'] === (string) $folder && $u['name'] === $l['name']); ?>
  <label>The rules library <?= e($l['name']) ?> <select name="libraries[<?= e($folder) ?>]">
    <?php if ($l['here']): ?><option value="new">Import it as a new library</option><?php endif ?>
    <?php foreach ($usable as $u): ?><option value="<?= (int) $u['id'] ?>"<?= $chosen === (string) $u['id'] || ($chosen === null && $same === $u) ? ' selected' : '' ?>>Use <?= e($u['name']) ?>, which is here</option><?php endforeach ?>
    <option value=""<?= $chosen === '' ? ' selected' : '' ?>>Go without it</option></select>
    <?php if (!$l['here']): ?><small>Its entries are not in the file, only its name.</small><?php endif ?></label>
  <?php endforeach ?>
  <?php if ($word === 'world'): ?><p class="quiet">The public wiki of the new world is off.</p><?php endif ?>
  <div class="row"><button>Import</button> <button class="second" name="action" value="cancel" formnovalidate>Cancel and remove the file</button></div>
</form>
</div>
