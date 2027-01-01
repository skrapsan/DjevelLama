<?php
use DjevelLama\Notes\CampaignDate;

$edit = $ctx['can_edit'];
$sets = $edit && !$ctx['is_world']; // only campaigns have a current date
$here = note_path($ctx, $note);
$calendar = $cal['calendar'];
if ($calendar === null): ?>
<?php if ($edit && $cal['error'] !== ''): ?><p class="error">The rules in this calendar's file cannot be used. <?= e($cal['error']) ?></p>
<?php elseif ($edit): ?>
<form method="post" class="stack start" action="<?= url("$here/calendar/start") ?>"><?= csrf() ?><p>Choose what to start from. You can change everything afterwards.</p>
  <div class="row"><button name="start" value="own">Our own calendar</button><button name="start" value="simple">12 months of 30 days</button><button name="start" value="empty">Empty</button></div></form>
<?php else: ?><p>This calendar has not been set up yet.</p><?php endif ?>
<?php return; endif;

['year' => $year, 'today' => $today, 'chosen' => $chosen, 'view' => $view, 'only' => $only] = $cal;
$month = $view === 'month' ? $cal['month'] : $chosen[1];
// Links keep the view and the choice of notes unless told otherwise.
$with = fn (string $view, string $only): string => ($view === 'month' ? '' : "&view=$view") . ($only === '' ? '' : "&only=$only");
$to = fn (array $d, ?string $in = null, ?string $of = null): string => url("$here?year={$d[0]}&month={$d[1]}" . (isset($d[2]) ? "&day={$d[2]}" : '') . $with($in ?? $view, $of ?? $only) . '#calendar');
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
$dayLink = fn (array $d, string $text): string => '<a class="to-day" href="' . $to($d, 'day') . '"' . ($d === $chosen ? ' aria-current="date"' : '') . '>' . $text . ($d === $today ? '<span class="unseen">, current date</span>' : '') . '</a>' . $moons($d);
$class = fn (array $d): string => trim(($d === $today ? 'is-today ' : '') . ($d === $chosen ? 'is-chosen' : ''));
$isHidden = fn (array $n): bool => $cal['revealed'] !== null && !isset($cal['revealed'][$n['uid']]);
$owner = fn (array $n): string => $n['campaign_id'] === null ? 'of-world' : 'of-campaign';
$noteUrl = fn (array $n): string => url(note_path($ctx, $n));
$addUrl = fn (array $d): string => url("/{$ctx['path']}/new?type=event&calendar={$note['uid']}&date=" . implode('-', $d));
// One link for each stretch of days in a week.
$bar = fn (array $x, int $first, int $last): string => '<a class="event-bar ' . $owner($x['note']) . ' span-' . ($last - $first + 1) . ($x['first'] < $first ? ' goes-back' : '') . ($x['last'] > $last ? ' goes-on' : '') . ($isHidden($x['note']) ? ' is-secret' : '')
    . '" href="' . $noteUrl($x['note']) . '" title="' . e($x['note']['title']) . '">' . icon($x['note']['type']) . ' ' . e($x['note']['title']) . ($isHidden($x['note']) ? '<span class="unseen">, hidden from players</span>' : '') . '</a>';
$range = fn (array $x): string => $calendar->formatRange($calendar->date($x['first']), $calendar->date($x['last']));
$festivals = function (array $list) use ($owner, $calendar, $year, $dayLink, $class, $cal, $noteUrl, $isHidden): void {
    if ($list) { ?>
  <ul class="festivals"><?php foreach ($list as $m): for ($d = 1, $n = $calendar->daysIn($year, $m); $d <= $n; $d++): $number = $calendar->number([$year, $m, $d]); ?><li class="<?= $class([$year, $m, $d]) ?>"><?= $dayLink([$year, $m, $d], e($calendar->months[$m - 1]['name'] . ($n > 1 ? " $d" : ''))) ?><?php foreach ($cal['events'] as $x): if ($x['first'] <= $number && $x['last'] >= $number): ?><a class="during <?= $owner($x['note']) ?><?= $isHidden($x['note']) ? ' is-secret' : '' ?>" href="<?= $noteUrl($x['note']) ?>"><?= icon($x['note']['type'], true) ?> <?= e($x['note']['title']) ?></a><?php endif; endforeach ?></li><?php endfor; endforeach ?></ul>
<?php }
};
// The cells of a week. A null is an empty place before or after the month.
$cells = function (array $dates, int $lineLimit, callable $label) use ($calendar, $cal, $class, $dayLink, $bar, $to, $edit, $addUrl): void {
    $numbers = array_map(fn ($d) => $d === null ? null : $calendar->number($d), $dates);
    $inside = array_filter($numbers, fn ($n) => $n !== null);
    [$from, $until] = [min($inside), max($inside)];
    $lines = CampaignDate::lines(array_values(array_filter($cal['events'], fn ($x) => $x['first'] <= $until && $x['last'] >= $from)));
    foreach ($dates as $i => $d): if ($d === null): ?><td class="none"></td><?php continue; endif; $n = $numbers[$i]; ?>
      <td class="<?= $class($d) ?>"><?= $dayLink($d, $label($d)) ?>
        <?php foreach (array_slice($lines, 0, $lineLimit) as $line): $at = array_find($line, fn ($x) => max($x['first'], $from) === $n); ?><?= $at ? $bar($at, $n, min($at['last'], $until)) : '<span class="event-gap"></span>' ?><?php endforeach ?>
        <?php if ($more = count(array_filter(array_merge(...array_slice($lines, $lineLimit)), fn ($x) => $x['first'] <= $n && $x['last'] >= $n))): ?><a class="more" href="<?= $to($d, 'day') ?>">+<?= $more ?> more</a><?php endif ?>
        <?php if ($edit): /* An extra for the mouse. The day itself has the same link for everyone. */ ?><a class="add-here" href="<?= $addUrl($d) ?>" title="New event" tabindex="-1" aria-hidden="true">+</a><?php endif ?></td>
<?php endforeach;
};
$shown = $cal['shown'];
$heading = match ($view) {
    'day' => $calendar->format($chosen, true),
    'week' => $calendar->formatRange($cal['days'][0], array_last($cal['days'])),
    default => $calendar->months[$month - 1]['name'] . ' ' . $calendar->year($year),
};
// Another view opens on the chosen day, or on the current date if it is in this month.
$focus = $chosen ?? ($today !== null && [$today[0], $today[1]] === [$year, $month] ? $today : [$year, $month, 1]);
?>
<section class="calendar" id="calendar" aria-label="Calendar">
  <div class="calendar-head">
    <nav aria-label="Move in the calendar">
      <?php if ($today): ?><a class="button second" href="<?= url("$here?" . ltrim($with($view, $only), '&')) ?>#calendar">Current date</a><?php endif ?>
      <?php foreach (['back' => ['Previous', 'prev', '&lsaquo;'], 'next' => ['Next', 'next', '&rsaquo;']] as $k => [$word, $rel, $arrow]): if ($cal[$k]): ?><a class="button second arrow" href="<?= $to($cal[$k]) ?>" rel="<?= $rel ?>" aria-label="<?= "$word $view" ?>"><span aria-hidden="true"><?= $arrow ?></span></a><?php endif; endforeach ?>
    </nav>
    <h2><?= e($heading) ?></h2>
    <nav class="views" aria-label="View"><?php foreach (['month' => 'Month', 'week' => 'Week', 'day' => 'Day'] as $k => $word): ?><a href="<?= $to($k === 'month' && $chosen === null ? [$year, $month] : $focus, $k) ?>"<?= $k === $view ? ' aria-current="true"' : '' ?>><?= $word ?></a><?php endforeach ?></nav>
    <?php if ($edit): ?><a class="button" href="<?= $addUrl($shown ?? $focus) ?>">New event</a><?php endif ?>
  </div>
  <?php if (!$ctx['is_world'] && !$ctx['is_library'] && $ctx['id']): $at = $view === 'month' && $chosen === null ? [$year, $month] : $focus; ?>
  <ul class="legend" aria-label="Show"><li><a href="<?= $to($at, null, '') ?>"<?= $only === '' ? ' aria-current="true"' : '' ?>>Everything</a></li><li><a class="of-world" href="<?= $to($at, null, 'world') ?>"<?= $only === 'world' ? ' aria-current="true"' : '' ?>><?= e($ctx['world_name']) ?></a></li><li><a class="of-campaign" href="<?= $to($at, null, 'campaign') ?>"<?= $only === 'campaign' ? ' aria-current="true"' : '' ?>><?= e($ctx['name']) ?></a></li></ul>
  <?php endif ?>
  <?php if ($view === 'month'):
    $columns = count($calendar->weekdays) ?: 10;
    $offset = $calendar->weekday([$year, $month, 1]) ?? 0;
    $days = $calendar->daysIn($year, $month);
    $festivals($cal['before']) ?>
  <table class="month">
    <?php if ($calendar->weekdays): ?><thead><tr><?php foreach ($calendar->weekdays as $w): ?><th scope="col"><abbr title="<?= e($w) ?>"><?= e(mb_substr($w, 0, 3)) ?></abbr><span><?= e($w) ?></span></th><?php endforeach ?></tr></thead><?php endif ?>
    <tbody>
    <?php for ($cell = 0; $cell < $offset + $days; $cell += $columns): ?><tr><?php
      $cells(array_map(fn ($i) => ($d = $i - $offset + 1) < 1 || $d > $days ? null : [$year, $month, $d], range($cell, $cell + $columns - 1)), 3, fn ($d) => (string) $d[2]) ?></tr>
    <?php endfor ?>
    </tbody>
  </table>
  <?php $festivals($cal['after']) ?>
  <?php elseif ($view === 'week'): ?>
  <table class="month week"><tbody><tr><?php $cells($cal['days'], 100, function (array $d) use ($calendar): string {
      $weekday = $calendar->weekday($d);
      $name = $weekday === null ? $calendar->months[$d[1] - 1]['name'] : $calendar->weekdays[$weekday];
      return '<abbr title="' . e($name) . '">' . e(mb_substr($name, 0, 3)) . '</abbr><span>' . e($name) . '</span> <strong>' . $d[2] . '</strong>';
  }) ?></tr></tbody></table>
  <?php endif ?>
  <?php if ($cal['events'] && $view !== 'day'): ?><ul class="month-list" aria-label="Events and sessions this <?= $view ?>"><?php foreach ($cal['events'] as $x): ?><li class="<?= $owner($x['note']) ?><?= $isHidden($x['note']) ? ' is-secret' : '' ?>"><a href="<?= $noteUrl($x['note']) ?>"><?= icon($x['note']['type'], true) ?> <?= e($x['note']['title']) ?></a> <small><?= e($range($x)) ?></small></li><?php endforeach ?></ul><?php endif ?>
  <form class="jump" action="<?= url($here) ?>#calendar"><?php foreach (array_filter(['view' => $view === 'month' ? '' : $view, 'only' => $only]) as $k => $v): ?><input type="hidden" name="<?= $k ?>" value="<?= $v ?>"><?php endforeach ?><label>Go to <select name="month"><?php foreach ($calendar->months as $i => $m): ?><option value="<?= $i + 1 ?>"<?= $i + 1 === $month ? ' selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach ?></select></label>
    <label><span class="unseen">Year</span><input name="year" inputmode="text" size="6" value="<?= $year ?>"></label> <button class="second">Go</button></form>
  <?php if ($cal['lost'] && $edit): ?><p class="error">The current date no longer exists in this calendar. Choose a day above to set it again.</p><?php endif ?>
  <?php if ($shown): ?>
  <div class="day<?= $view === 'day' ? ' alone' : '' ?>"><?php if ($view === 'month'): ?><h3><?= e($calendar->format($shown, true)) ?><?php if ($shown === $today): ?> <span class="quiet">Current date</span><?php endif ?></h3><?php elseif ($shown === $today): ?><p><strong>Current date</strong></p><?php endif ?>
    <?php foreach ($all = $calendar->moons($shown) as $i => $m): ?><p class="quiet"><?php if (count($all) > 1): ?><svg class="moon moon-<?= $i % 4 + 1 ?>" aria-hidden="true"><use href="<?= asset('icons.svg') ?>#moon-full"/></svg> <?php endif ?><?= e($m['name']) ?>: <?= e(lcfirst($m['phase'])) ?></p><?php endforeach ?>
    <?php foreach ($cal['elsewhere'] as $a): ?><p class="quiet"><?= e($a['text']) ?> in <a href="<?= url(note_path($ctx, $a['note']) . "?year={$a['start'][0]}&month={$a['start'][1]}&day={$a['start'][2]}#calendar") ?>"><?= e($a['note']['title']) ?></a></p><?php endforeach ?>
    <?php if ($cal['on_day']): ?><ul class="on-day"><?php foreach ($cal['on_day'] as $x): ?><li class="<?= $owner($x['note']) ?><?= $isHidden($x['note']) ? ' is-secret' : '' ?>"><a href="<?= $noteUrl($x['note']) ?>"><?= icon($x['note']['type'], true) ?> <?= e($x['note']['title']) ?></a><?php if ($x['first'] !== $x['last'] || $isHidden($x['note'])): ?> <small><?= $x['first'] !== $x['last'] ? e($range($x)) : '' ?><?= $isHidden($x['note']) ? ($x['first'] !== $x['last'] ? ', hidden' : 'Hidden') : '' ?></small><?php endif ?></li><?php endforeach ?></ul><?php elseif ($view === 'day'): ?><p>Nothing on this day.</p><?php endif ?>
    <?php if ($today && $shown !== $today): $diff = $calendar->number($shown) - $calendar->number($today); ?><p class="quiet"><?= abs($diff) . (abs($diff) === 1 ? ' day ' : ' days ') . ($diff > 0 ? 'after' : 'before') ?> the current date</p><?php endif ?>
    <?php if ($edit): ?><p><a href="<?= $addUrl($shown) ?>">Add an event on this day</a></p><?php endif ?>
    <?php if ($sets && $shown !== $today): ?>
    <form method="post" action="<?= url("$here/date") ?>"><?= csrf() ?><?php foreach (['year', 'month', 'day'] as $i => $k): ?><input type="hidden" name="<?= $k ?>" value="<?= $shown[$i] ?>"><?php endforeach ?>
      <button>Make this the current date</button><?php if ($cal['other']): ?> <small>The campaign uses <?= e($cal['other']['title']) ?> now. This switches it to <?= e($note['title']) ?>.</small><?php endif ?></form>
    <?php elseif ($sets): $back = $here; require __DIR__ . '/move_date.php'; if ($cal['other']): ?>
    <form method="post" action="<?= url("$here/date") ?>"><?= csrf() ?><?php foreach (['year', 'month', 'day'] as $i => $k): ?><input type="hidden" name="<?= $k ?>" value="<?= $shown[$i] ?>"><?php endforeach ?>
      <button class="second">Use this calendar for the campaign</button> <small>The front page shows the current date in <?= e($cal['other']['title']) ?> now.</small></form><?php endif; endif ?>
  </div>
  <?php elseif ($sets && !$cal['lost'] && $view === 'month'): ?><p class="quiet">Choose a day to make it the campaign's current date.</p><?php endif ?>
  <?php if ($cal['misfits']): ?><div class="error"><p>These notes have dates that no longer exist in this calendar. Open each one to set its date again.</p><ul><?php foreach ($cal['misfits'] as $n): ?><li><a href="<?= url("/{$ctx['path']}/note/{$n['uid']}/edit") ?>"><?= e($n['title']) ?></a></li><?php endforeach ?></ul></div><?php endif ?>
  <?php if ($edit): ?><p><a href="<?= url("$here/calendar") ?>">Change months, weekdays and moons</a></p>
  <?php foreach ($cal['links'] as $l): ?><p><?php if ($l['own'] === ''): ?><span class="error">The link to <?= e($l['note']['title']) ?> uses a day that no longer exists.</span><?php else: ?><?= e($l['own']) ?> is the same day as <?= e($l['other']) ?> in <a href="<?= $noteUrl($l['note']) ?>"><?= e($l['note']['title']) ?></a>.<?php endif ?> <a href="<?= url("/{$ctx['path']}/note/{$l['from']}/link") ?>">Change<span class="unseen"> the link to <?= e($l['note']['title']) ?></span></a></p><?php endforeach ?>
  <?php if ($cal['can_link']): ?><p><a href="<?= url("$here/link") ?>">Link to another calendar</a></p><?php endif ?>
  <?php endif ?>
</section>
