<?php
$edit = $ctx['can_edit'];
$here = "/c/{$ctx['slug']}/note/{$note['uid']}";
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
$dayLink = fn (array $d, string $text): string => '<a href="' . $to($d) . '"' . ($d === $chosen ? ' aria-current="date"' : '') . '>' . e($text) . ($d === $today ? '<span class="unseen">, current date</span>' : '') . '</a>' . $moons($d);
$class = fn (array $d): string => trim(($d === $today ? 'is-today ' : '') . ($d === $chosen ? 'is-chosen' : ''));
$festivals = function (array $list) use ($calendar, $year, $dayLink, $class): void {
    if ($list) { ?>
  <ul class="festivals"><?php foreach ($list as $m): for ($d = 1, $n = $calendar->daysIn($year, $m); $d <= $n; $d++): ?><li class="<?= $class([$year, $m, $d]) ?>"><?= $dayLink([$year, $m, $d], $calendar->months[$m - 1]['name'] . ($n > 1 ? " $d" : '')) ?></li><?php endfor; endforeach ?></ul>
<?php }
};
$columns = count($calendar->weekdays) ?: 10;
$offset = $calendar->weekday([$year, $month, 1]) ?? 0;
$days = $calendar->daysIn($year, $month);
$shown = $chosen ?? $today;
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
    <?php for ($cell = 0; $cell < $offset + $days; $cell += $columns): ?><tr><?php for ($i = $cell; $i < $cell + $columns; $i++): $d = [$year, $month, $i - $offset + 1]; ?>
      <?php if ($d[2] < 1 || $d[2] > $days): ?><td class="none"></td><?php else: ?><td class="<?= $class($d) ?>"><?= $dayLink($d, (string) $d[2]) ?></td><?php endif ?>
    <?php endfor ?></tr><?php endfor ?>
    </tbody>
  </table>
  <?php $festivals($cal['after']) ?>
  <form class="jump" action="<?= url($here) ?>#calendar"><label>Go to <select name="month"><?php foreach ($calendar->months as $i => $m): ?><option value="<?= $i + 1 ?>"<?= $i + 1 === $month ? ' selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach ?></select></label>
    <label><span class="unseen">Year</span><input name="year" inputmode="text" size="6" value="<?= $year ?>"></label> <button class="second">Go</button></form>
  <?php if ($cal['lost'] && $edit): ?><p class="error">The current date no longer exists in this calendar. Choose a day above to set it again.</p><?php endif ?>
  <?php if ($shown): ?>
  <div class="day"><h3><?= e($calendar->format($shown, true)) ?><?php if ($shown === $today): ?> <span class="quiet">Current date</span><?php endif ?></h3>
    <?php foreach ($all = $calendar->moons($shown) as $i => $m): ?><p class="quiet"><?php if (count($all) > 1): ?><svg class="moon moon-<?= $i % 4 + 1 ?>" aria-hidden="true"><use href="<?= asset('icons.svg') ?>#moon-full"/></svg> <?php endif ?><?= e($m['name']) ?>: <?= e(lcfirst($m['phase'])) ?></p><?php endforeach ?>
    <?php if ($today && $shown !== $today): $diff = $calendar->number($shown) - $calendar->number($today); ?><p class="quiet"><?= abs($diff) . (abs($diff) === 1 ? ' day ' : ' days ') . ($diff > 0 ? 'after' : 'before') ?> the current date</p><?php endif ?>
    <?php if ($edit && $shown !== $today): ?>
    <form method="post" action="<?= url("$here/date") ?>"><?= csrf() ?><?php foreach (['year', 'month', 'day'] as $i => $k): ?><input type="hidden" name="<?= $k ?>" value="<?= $shown[$i] ?>"><?php endforeach ?>
      <button>Make this the current date</button><?php if ($cal['other']): ?> <small>The campaign uses <?= e($cal['other']['title']) ?> now. This switches it to <?= e($note['title']) ?>.</small><?php endif ?></form>
    <?php elseif ($edit): $back = $here; require __DIR__ . '/move_date.php'; endif ?>
  </div>
  <?php elseif ($edit && !$cal['lost']): ?><p class="quiet">Choose a day to make it the campaign's current date.</p><?php endif ?>
  <?php if ($edit): ?><p><a href="<?= url("$here/calendar") ?>">Change months, weekdays and moons</a></p><?php endif ?>
</section>
