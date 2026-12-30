<?= csrf() ?>
  <label>Note <select name="note"><option value="">None, only a label</option><option value="new"<?= $choice === 'new' ? ' selected' : '' ?>>One I have not written yet, named by the label</option>
    <option value="keep"<?= $choice === 'keep' ? ' selected' : ' hidden disabled' ?>>Not written yet<?= $pin['note'] !== '' ? ': ' . e($pin['note']) : '' ?></option>
    <?php foreach ($choices as [$depth, $n]): if ($n['uid'] !== $note['uid']): ?><option value="<?= e($n['uid']) ?>"<?= $n['uid'] === $choice ? ' selected' : '' ?>><?= str_repeat('&nbsp;&nbsp;&nbsp;', $depth) . e($n['title']) ?></option><?php endif; endforeach ?></select>
    <small>Players never see the pin before this note is revealed to them.</small></label>
  <label>Label <input name="label" value="<?= e($pin['label']) ?>" maxlength="150"><small>Shown instead of the note's title.</small></label>
  <fieldset class="who"><legend>Who can see this pin?</legend>
    <label><input type="radio" name="who" value="open"<?= $pin['hidden'] ? '' : ' checked' ?>> Everyone who can see the map and the pin's note</label>
    <label><input type="radio" name="who" value="chosen"<?= $pin['hidden'] ? ' checked' : '' ?>> Only those I choose</label>
    <div class="to"><?php if (!$ctx['is_world']): ?><label><input type="checkbox" name="to[]" value="0"<?= in_array(0, $to, true) ? ' checked' : '' ?>> The whole party</label>
    <?php foreach ($ctx['players'] as $p): ?><label><input type="checkbox" name="to[]" value="<?= (int) $p['id'] ?>"<?= in_array((int) $p['id'], $to, true) ? ' checked' : '' ?>> <?= e($p['username']) ?></label><?php endforeach ?><?php endif ?>
    <?php if ($ctx['may_publish']): ?><label><input type="checkbox" name="to[]" value="-1"<?= in_array(-1, $to, true) ? ' checked' : '' ?>> Everyone, also in the public wiki</label><?php endif ?>
    <small><?= $ctx['is_world'] ? 'Leave this empty to choose under each campaign instead.' : 'Tick nobody to keep it hidden for now.' ?></small></div>
  </fieldset>
  <div class="row place"><label class="grow">Percent from the left <input name="x" inputmode="decimal" value="<?= e($pin['x']) ?>" required></label>
  <label class="grow">Percent from the top <input name="y" inputmode="decimal" value="<?= e($pin['y']) ?>" required></label></div>
