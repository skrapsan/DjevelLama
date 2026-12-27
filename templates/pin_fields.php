<?= csrf() ?>
  <label>Note <select name="note"><option value="">None, only a label</option><option value="new"<?= $choice === 'new' ? ' selected' : '' ?>>One I have not written yet, named by the label</option>
    <option value="keep"<?= $choice === 'keep' ? ' selected' : ' hidden disabled' ?>>Not written yet<?= $pin['note'] !== '' ? ': ' . e($pin['note']) : '' ?></option>
    <?php foreach ($choices as [$depth, $n]): if ($n['uid'] !== $note['uid']): ?><option value="<?= e($n['uid']) ?>"<?= $n['uid'] === $choice ? ' selected' : '' ?>><?= str_repeat('&nbsp;&nbsp;&nbsp;', $depth) . e($n['title']) ?></option><?php endif; endforeach ?></select>
    <small>Players see the pin once this note is revealed to them.</small></label>
  <label>Label <input name="label" value="<?= e($pin['label']) ?>" maxlength="150"><small>Shown instead of the note's title. A pin with only a label is seen by everyone who can see the map.</small></label>
  <div class="row place"><label class="grow">Percent from the left <input name="x" inputmode="decimal" value="<?= e($pin['x']) ?>" required></label>
  <label class="grow">Percent from the top <input name="y" inputmode="decimal" value="<?= e($pin['y']) ?>" required></label></div>
