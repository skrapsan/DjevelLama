<?php
use DjevelLama\Notes\CampaignDate;

$edit = $ctx['can_edit'];
$sets = $edit && !$ctx['is_world']; // only campaigns have a current date
$here = "/{$ctx['path']}/note/{$note['uid']}";
$calendar = $cal['calendar'];
if ($calendar === null): ?>
<?php if ($edit && $cal['error'] !== ''): ?><p class="error">The rules in this calendar's file cannot be used. <?= e($cal['error']) ?></p>
<?php elseif ($edit): ?>
<form method="post" class="stack start" action="<?= url("$here/calendar/start") ?>"><?= csrf() ?><p>Choose what to start from. You can change everything afterwards.</p>
  <div class="row"><button name="start" value="own">Our own calendar</button><button name="start" value="simple">12 months of 30 days</button><button name="start" value="empty">Empty</button></div></form>
<?php else: ?><p>Your game master has not set up this calendar yet.</p><?php endif ?>
<?php return; endif;

['year' => $year, 'month' => $month, 'today' => $today, 'chosen' => $chosen] = $cal;
$to = fn (array $d): string => url("$here?year={$d[0]}&month={$d[1]}" . (isset($d[2]) ? "&day={$d[2]}" : '') . '#calendar');
$moons = function (array $date) use ($calendar): string {
    $h = '';
    foreach ($calendar->moons($date) as $i => $m) {
        if ($m['mark'] !== '') {
            $label = e("{$m['name']}: " . lcfirst($m['phase']));
            $h .= '<svg class="moon moon-' . ($i % 4 + 1) . '" role="img" aria-label="' . $label . '"><title>' . $label . '</title><use href="' . asset('icons.svg') . "#moon-{$m['mark']}\"/></svg>";
        }
    }
    return $h;
};
$dayLink = fn (array $d, string $text): string => '<a class="to-day" href="' . $to($d) . '"' . ($d === $chosen ? ' aria-current="date"' : '') . '>' . e($text) . ($d === $today ? '<span class="unseen">, current date</span>' : '') . '</a>' . $moons($d);
$class = fn (array $d): string => trim(($d === $today ? 'is-today ' : '') . ($d === $chosen ? 'is-chosen' : ''));
$isHidden = fn (array $n): bool => $cal['revealed'] !== null && !isset($cal['revealed'][$n['uid']]);
$noteUrl = fn (array $n): string => url("/{$ctx['path']}/note/{$n['uid']}");
$kind = fn (array $n): string => in_array($n['type'], ['event', 'session'], true) ? $n['type'] : 'other';
// One link for each stretch of days in a row of the month.
$bar = fn (array $x, int $first, int $last): string => '<a class="event-bar is-' . $kind($x['note']) . ' span-' . ($last - $first + 1) . ($x['first'] < $first ? ' goes-back' : '') . ($x['last'] > $last ? ' goes-on' : '') . ($isHidden($x['note']) ? ' is-secret' : '')
    . '" href="' . $noteUrl($x['note']) . '" title="' . e($x['note']['title']) . '">' . icon($x['note']['type']) . ' ' . e($x['note']['title']) . ($isHidden($x['note']) ? '<span class="unseen">, hidden from players</span>' : '') . '</a>';
$range = fn (array $x): string => $calendar->formatRange($calendar->date($x['first']), $calendar->date($x['last']));
$festivals = function (array $list) use ($calendar, $year, $dayLink, $class, $cal, $noteUrl, $isHidden): void {
    if ($list) { ?>
  <ul class="festivals"><?php foreach ($list as $m): for ($d = 1, $n = $calendar->daysIn($year, $m); $d <= $n; $d++): $number = $calendar->number([$year, $m, $d]); ?><li class="<?= $class([$year, $m, $d]) ?>"><?= $dayLink([$year, $m, $d], $calendar->months[$m - 1]['name'] . ($n > 1 ? " $d" : '')) ?><?php foreach ($cal['events'] as $x): if ($x['first'] <= $number && $x['last'] >= $number): ?><a class="during<?= $isHidden($x['note']) ? ' is-secret' : '' ?>" href="<?= $noteUrl($x['note']) ?>"><?= icon($x['note']['type'], true) ?> <?= e($x['note']['title']) ?></a><?php endif; endforeach ?></li><?php endfor; endforeach ?></ul>
<?php }
};
$columns = count($calendar->weekdays) ?: 10;
$offset = $calendar->weekday([$year, $month, 1]) ?? 0;
$days = $calendar->daysIn($year, $month);
$firstNumber = $calendar->number([$year, $month, 1]);
$shown = $cal['shown'];
?>
<section class="calendar" id="calendar" aria-label="Calendar">
  <div class="calendar-head">
    <h2><?= e($calendar->months[$month - 1]['name'] . ' ' . $calendar->year($year)) ?></h2>
    <nav aria-label="Months">
      <?php if ($p = $calendar->turn($year, $month, -1)): ?><a class="button second" href="<?= $to($p) ?>" rel="prev"><span aria-hidden="true">&lsaquo;</span> <?= e($calendar->months[$p[1] - 1]['name']) ?></a><?php endif ?>
      <?php if ($p = $calendar->turn($year, $month, 1)): ?><a class="button second" href="<?= $to($p) ?>" rel="next"><?= e($calendar->months[$p[1] - 1]['name']) ?> <span aria-hidden="true">&rsaquo;</span></a><?php endif ?>
      <?php if ($today): ?><a class="button second" href="<?= url($here) ?>#calendar">Current date</a><?php endif ?>
    </nav>
  </div>
  <?php $festivals($cal['before']) ?>
  <table class="month">
    <?php if ($calendar->weekdays): ?><thead><tr><?php foreach ($calendar->weekdays as $w): ?><th scope="col"><abbr title="<?= e($w) ?>"><?= e(mb_substr($w, 0, 3)) ?></abbr><span><?= e($w) ?></span></th><?php endforeach ?></tr></thead><?php endif ?>
    <tbody>
    <?php for ($cell = 0; $cell < $offset + $days; $cell += $columns):
        $from = $firstNumber + max(0, $cell - $offset);
        $until = $firstNumber + min($days, $cell - $offset + $columns) - 1;
        $lines = CampaignDate::lines(array_values(array_filter($cal['events'], fn ($x) => $x['first'] <= $until && $x['last'] >= $from))); ?>
    <tr><?php for ($i = $cell; $i < $cell + $columns; $i++): $d = [$year, $month, $i - $offset + 1]; $n = $firstNumber + $d[2] - 1; ?>
      <?php if ($d[2] < 1 || $d[2] > $days): ?><td class="none"></td><?php else: ?><td class="<?= $class($d) ?>"><?= $dayLink($d, (string) $d[2]) ?>
        <?php foreach (array_slice($lines, 0, 3) as $line): $at = array_find($line, fn ($x) => max($x['first'], $from) === $n); ?><?= $at ? $bar($at, $n, min($at['last'], $until)) : '<span class="event-gap"></span>' ?><?php endforeach ?>
        <?php if ($more = count(array_filter(array_merge(...array_slice($lines, 3)), fn ($x) => $x['first'] <= $n && $x['last'] >= $n))): ?><a class="more" href="<?= $to($d) ?>">+<?= $more ?> more</a><?php endif ?></td><?php endif ?>
    <?php endfor ?></tr><?php endfor ?>
    </tbody>
  </table>
  <?php $festivals($cal['after']) ?>
  <?php if ($cal['events']): ?><ul class="month-list" aria-label="Events and sessions this month"><?php foreach ($cal['events'] as $x): ?><li><a href="<?= $noteUrl($x['note']) ?>"><?= icon($x['note']['type'], true) ?> <?= e($x['note']['title']) ?></a> <small><?= e($range($x)) ?></small></li><?php endforeach ?></ul><?php endif ?>
  <form class="jump" action="<?= url($here) ?>#calendar"><label>Go to <select name="month"><?php foreach ($calendar->months as $i => $m): ?><option value="<?= $i + 1 ?>"<?= $i + 1 === $month ? ' selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach ?></select></label>
    <label><span class="unseen">Year</span><input name="year" inputmode="text" size="6" value="<?= $year ?>"></label> <button class="second">Go</button></form>
  <?php if ($cal['lost'] && $edit): ?><p class="error">The current date no longer exists in this calendar. Choose a day above to set it again.</p><?php endif ?>
  <?php if ($shown): ?>
  <div class="day"><h3><?= e($calendar->format($shown, true)) ?><?php if ($shown === $today): ?> <span class="quiet">Current date</span><?php endif ?></h3>
    <?php foreach ($all = $calendar->moons($shown) as $i => $m): ?><p class="quiet"><?php if (count($all) > 1): ?><svg class="moon moon-<?= $i % 4 + 1 ?>" aria-hidden="true"><use href="<?= asset('icons.svg') ?>#moon-full"/></svg> <?php endif ?><?= e($m['name']) ?>: <?= e(lcfirst($m['phase'])) ?></p><?php endforeach ?>
    <?php foreach ($cal['elsewhere'] as $a): ?><p class="quiet"><?= e($a['text']) ?> in <a href="<?= url("/{$ctx['path']}/note/{$a['note']['uid']}?year={$a['start'][0]}&month={$a['start'][1]}&day={$a['start'][2]}#calendar") ?>"><?= e($a['note']['title']) ?></a></p><?php endforeach ?>
    <?php if ($cal['on_day']): ?><ul class="on-day"><?php foreach ($cal['on_day'] as $x): ?><li><a href="<?= $noteUrl($x['note']) ?>"><?= icon($x['note']['type'], true) ?> <?= e($x['note']['title']) ?></a><?php if ($x['first'] !== $x['last'] || $isHidden($x['note'])): ?> <small><?= $x['first'] !== $x['last'] ? e($range($x)) : '' ?><?= $isHidden($x['note']) ? ($x['first'] !== $x['last'] ? ', hidden' : 'Hidden') : '' ?></small><?php endif ?></li><?php endforeach ?></ul><?php endif ?>
    <?php if ($today && $shown !== $today): $diff = $calendar->number($shown) - $calendar->number($today); ?><p class="quiet"><?= abs($diff) . (abs($diff) === 1 ? ' day ' : ' days ') . ($diff > 0 ? 'after' : 'before') ?> the current date</p><?php endif ?>
    <?php if ($edit): ?><p><a href="<?= url("/{$ctx['path']}/new?type=event&calendar={$note['uid']}&date=" . implode('-', $shown)) ?>">Add an event on this day</a></p><?php endif ?>
    <?php if ($sets && $shown !== $today): ?>
    <form method="post" action="<?= url("$here/date") ?>"><?= csrf() ?><?php foreach (['year', 'month', 'day'] as $i => $k): ?><input type="hidden" name="<?= $k ?>" value="<?= $shown[$i] ?>"><?php endforeach ?>
      <button>Make this the current date</button><?php if ($cal['other']): ?> <small>The campaign uses <?= e($cal['other']['title']) ?> now. This switches it to <?= e($note['title']) ?>.</small><?php endif ?></form>
    <?php elseif ($sets): $back = $here; require __DIR__ . '/move_date.php'; if ($cal['other']): ?>
    <form method="post" action="<?= url("$here/date") ?>"><?= csrf() ?><?php foreach (['year', 'month', 'day'] as $i => $k): ?><input type="hidden" name="<?= $k ?>" value="<?= $shown[$i] ?>"><?php endforeach ?>
      <button class="second">Use this calendar for the campaign</button> <small>The front page shows the current date in <?= e($cal['other']['title']) ?> now.</small></form><?php endif; endif ?>
  </div>
  <?php elseif ($sets && !$cal['lost']): ?><p class="quiet">Choose a day to make it the campaign's current date.</p><?php endif ?>
  <?php if ($cal['misfits']): ?><div class="error"><p>These notes have dates that no longer exist in this calendar. Open each one to set its date again.</p><ul><?php foreach ($cal['misfits'] as $n): ?><li><a href="<?= url("/{$ctx['path']}/note/{$n['uid']}/edit") ?>"><?= e($n['title']) ?></a></li><?php endforeach ?></ul></div><?php endif ?>
  <?php if ($edit): ?><p><a href="<?= url("$here/calendar") ?>">Change months, weekdays and moons</a></p>
  <?php foreach ($cal['links'] as $l): ?><p><?php if ($l['own'] === ''): ?><span class="error">The link to <?= e($l['note']['title']) ?> uses a day that no longer exists.</span><?php else: ?><?= e($l['own']) ?> is the same day as <?= e($l['other']) ?> in <a href="<?= $noteUrl($l['note']) ?>"><?= e($l['note']['title']) ?></a>.<?php endif ?> <a href="<?= url("/{$ctx['path']}/note/{$l['from']}/link") ?>">Change<span class="unseen"> the link to <?= e($l['note']['title']) ?></span></a></p><?php endforeach ?>
  <?php if ($cal['can_link']): ?><p><a href="<?= url("$here/link") ?>">Link to another calendar</a></p><?php endif ?>
  <?php endif ?>
</section>
