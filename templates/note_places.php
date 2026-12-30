<?php // When and where a note is. Used by the app and the public wiki. ?>
  <?php if ($when || $played): ?><div class="when">
    <?php if ($when): ?><p><?php if ($when['text'] !== ''): ?><?= icon('calendar') ?> <a href="<?= url($when['url']) ?>"><?= e($when['text']) ?></a><?php else: ?><span class="error">Its date no longer exists in <?= e($when['note']['title']) ?>.</span> <a href="<?= url("/{$ctx['path']}/note/{$note['uid']}/edit") ?>">Set it again</a><?php endif ?>
    <?php foreach ($when['also'] as $a): ?><small><?= e($a['text']) ?> in <a href="<?= url(note_path($ctx, $a['note']) . "?year={$a['start'][0]}&month={$a['start'][1]}&day={$a['start'][2]}#calendar") ?>"><?= e($a['note']['title']) ?></a></small><?php endforeach ?>
    <?php if ($when['closed'] && $when['text'] !== ''): ?><small>Players see this date once you reveal <a href="<?= url("/{$ctx['path']}/note/{$when['note']['uid']}") ?>"><?= e($when['note']['title']) ?></a>.</small><?php endif ?></p><?php endif ?>
    <?php if ($played): ?><p class="quiet">Played <?= $played->format('j F Y') ?></p><?php endif ?></div><?php endif ?>
  <?php $mapLink = fn (array $m): string => '<a href="' . url(note_path($ctx, $m) . "#{$m['pin']}") . '">' . icon('map') . ' ' . e($m['title']) . '</a>'; ?>
  <?php if ($note['type'] === 'map' && $onMaps): ?><nav class="larger" aria-label="Larger maps"><span>Zoom out to</span><ul><?php foreach ($onMaps as $m): ?><li><?= $mapLink($m) ?></li><?php endforeach ?></ul></nav><?php endif ?>
