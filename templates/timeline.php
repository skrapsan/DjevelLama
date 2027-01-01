<?php
use DjevelLama\Notes\Types;

$noteUrl = fn (array $n): string => url(note_path($ctx, $n));
$filtered = $type !== '' || $tag !== '';
?>
<div class="head"><h1>Timeline</h1>
<?php if ($ctx['can_edit'] && $uid !== null): ?><a class="button" href="<?= url("/{$ctx['path']}/new?type=event") ?>">New event</a><?php endif ?></div>
<?php if ($uid === null): ?>
<p><?php if ($ctx['can_edit']): ?>The timeline shows every note with a date in the game world. First <a href="<?= url("/{$ctx['path']}/new?type=calendar") ?>">create a calendar</a>.<?php else: ?>Nothing here has been revealed yet.<?php endif ?></p>
<?php return; endif ?>
<form class="filters">
  <?php if (count($calendars) > 1): ?><label>Calendar <select name="calendar"><?php foreach ($calendars as $k => $x): ?><option value="<?= e($k) ?>"<?= (string) $k === $uid ? ' selected' : '' ?>><?= e($x['note']['title']) ?></option><?php endforeach ?></select></label><?php endif ?>
  <?php if (count($types) > 1): ?><label>Type <select name="type"><option value="">All</option><?php foreach ($types as $k => $t): ?><option value="<?= e($k) ?>"<?= $k === $type ? ' selected' : '' ?>><?= e($t[0]) ?></option><?php endforeach ?></select></label><?php endif ?>
  <?php if ($tags): ?><label>Tag <select name="tag"><option value="">All</option><?php foreach ($tags as $t): ?><option<?= $t === $tag ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach ?></select></label><?php endif ?>
  <?php if (count($calendars) > 1 || count($types) > 1 || $tags): ?><button class="second">Show</button><?php endif ?>
  <?php if ($filtered): ?><a href="<?= url("/{$ctx['path']}/timeline?calendar=$uid") ?>">Show everything</a><?php endif ?>
</form>
<?php if (!$years): ?>
<p><?= $filtered ? 'Nothing matches this choice.' : ($ctx['can_edit'] ? 'No notes have a date yet. Add an event from the calendar, or open Date when you edit a note.' : 'Nothing here has been revealed yet.') ?></p>
<?php endif ?>
<?php if ($years || $today):
    $calendar = $calendars[$uid]['calendar'];
    // The line for the current date goes before the first thing that starts after it.
    if ($today) {
        $years += [$today['year'] => []];
        ksort($years);
    }
    $marker = $today ? '<li class="now"' . ' id="now"><strong>Current date</strong> ' . e($today['text']) . '</li>' : '';
?>
<?php $all = array_merge(...array_values($years)); if (count(array_unique(array_map(fn ($x) => $x['note']['campaign_id'] === null, $all))) > 1): ?>
<ul class="legend" aria-label="Colours"><li><span class="of-world"><?= e($ctx['world_name']) ?></span></li><li><span class="of-campaign"><?= e($ctx['name']) ?></span></li></ul>
<?php endif ?>
<div class="timeline">
<?php foreach ($years as $year => $entries): $placed = $today === null || $year !== $today['year']; ?>
  <section><h2><?= e($calendar->year($year)) ?></h2>
  <ol>
  <?php foreach ($entries as $x):
      if (!$placed && $x['first'] > $today['number']) { echo $marker; $placed = true; }
      $going = $today && $x['first'] < $today['number'] && $x['last'] >= $today['number'];
      $n = $x['note']; ?>
    <li class="<?= $n['campaign_id'] === null ? 'of-world' : 'of-campaign' ?><?= $audience !== null && !isset($audience[$n['uid']]) ? ' is-secret' : '' ?>">
      <span class="date"><?= e($x['text']) ?><?php if ($x['last'] > $x['first']): ?>, <?= $x['last'] - $x['first'] + 1 ?> days<?php endif ?></span>
      <a href="<?= $noteUrl($n) ?>"><?= icon($n['type'], true) ?> <?= e($n['title']) ?></a>
      <?php $more = array_filter([$x['yearly'] ? 'Every year' : '', $going ? 'Still going on' : '', $x['played'] ? 'Played ' . $x['played']->format('j F Y') : '', $audience !== null && !isset($audience[$n['uid']]) ? 'Hidden from players' : '']);
      if ($more): ?><small><?= e(implode(', ', array_map(fn ($i, $m) => $i ? lcfirst($m) : $m, range(0, count($more) - 1), $more))) ?></small><?php endif ?></li>
  <?php endforeach; if (!$placed) { echo $marker; } ?>
  </ol></section>
<?php endforeach ?>
</div>
<?php endif ?>
<?php if ($apart): ?><p class="quiet">Not shown: dates in <?= implode(', ', array_map(fn ($x) => '<a href="' . $noteUrl($x['note']) . '">' . e($x['note']['title']) . '</a>', $apart)) ?>, since <?= count($apart) === 1 ? 'that calendar is' : 'those calendars are' ?> not linked to this one.</p><?php endif ?>
