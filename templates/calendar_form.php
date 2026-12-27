<?php
$here = "/c/{$ctx['slug']}/note/{$note['uid']}";
$monthRow = function (int|string $i, array $m): void { ?>
    <tr><td><input type="hidden" name="months[<?= $i ?>][was]" value="<?= e($m['was'] ?? 0) ?>"><input name="months[<?= $i ?>][name]" value="<?= e($m['name'] ?? '') ?>" maxlength="60" aria-label="Name"></td>
      <td><input name="months[<?= $i ?>][days]" value="<?= e($m['days'] ?? '') ?>" inputmode="numeric" size="4" aria-label="Days"></td>
      <td><input name="months[<?= $i ?>][leap]" value="<?= e($m['leap'] ?? '') ?>" inputmode="numeric" size="4" aria-label="Days in leap years"></td>
      <td><select name="months[<?= $i ?>][kind]" aria-label="Kind"><option value="month">Month</option><option value="festival"<?= empty($m['festival']) ? '' : ' selected' ?>>Festival days</option></select></td>
      <td class="row-tools"></td></tr>
<?php };
$moonRow = function (int|string $i, array $m) use ($in): void { $full = $m['full'] ?? [1, 1, 1]; ?>
    <tr><td><input name="moons[<?= $i ?>][name]" value="<?= e($m['name'] ?? '') ?>" maxlength="60" aria-label="Name"></td>
      <td><input name="moons[<?= $i ?>][cycle]" value="<?= e($m['cycle'] ?? '') ?>" inputmode="decimal" size="8" aria-label="Days from full moon to full moon"></td>
      <td class="full"><input name="moons[<?= $i ?>][day]" value="<?= e($full[2]) ?>" inputmode="numeric" size="3" aria-label="Day of a full moon">
        <select name="moons[<?= $i ?>][month]" aria-label="Month of a full moon"><?php foreach ($in['months'] as $k => $x): if (!empty($x['was'])): ?><option value="<?= (int) $x['was'] ?>"<?= $k + 1 === $full[1] ? ' selected' : '' ?>><?= e($x['name']) ?></option><?php endif; endforeach ?></select>
        <input name="moons[<?= $i ?>][year]" value="<?= e($full[0]) ?>" inputmode="text" size="6" aria-label="Year of a full moon"></td>
      <td class="row-tools"></td></tr>
<?php }; ?>
<h1>Set up <?= e($note['title']) ?></h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" class="stack calendar-form" action="<?= url("$here/calendar") ?>"><?= csrf() ?><input type="hidden" name="hash" value="<?= e($hash) ?>">
  <h2>Months</h2>
  <p>In the order of the year. Festival days belong to no month and no weekday, such as a midwinter feast between two months. A festival that only happens in leap years has 0 days, and 1 in leap years.</p>
  <div class="scroll"><table data-rows="months"><thead><tr><th>Name</th><th>Days</th><th>In leap years</th><th>Kind</th><th></th></tr></thead><tbody>
<?php foreach ($in['months'] as $i => $m) { $monthRow($i, $m); } for ($n = count($in['months']), $i = $n; $i < $n + 3; $i++) { $monthRow($i, []); } ?>
  </tbody></table></div>
  <h2>Leap years</h2>
  <p>Leave empty if every year is the same length. Our own calendar has one every 4 years, but not every 100, except every 400.</p>
  <div class="row"><?php foreach (['every' => 'Every … years', 'except' => 'But not every …', 'unless' => 'Except every …'] as $k => $label): ?><label><?= $label ?> <input name="leap_<?= $k ?>" value="<?= e(($in['leap'][$k] ?? 0) ?: '') ?>" inputmode="numeric" size="6"></label><?php endforeach ?></div>
  <h2>Week</h2>
  <div class="row"><label class="grow">Weekdays <textarea name="weekdays" rows="8"><?= "\n" . e(implode("\n", $in['weekdays'])) ?></textarea><small>One per line. Leave empty for a calendar without weeks.</small></label>
  <label>Year 1 starts on weekday number <input name="first_weekday" value="<?= e($in['first_weekday']) ?>" inputmode="numeric" size="4"><small>1 is the first in the list.</small></label></div>
  <h2>Moons</h2>
  <div class="scroll"><table data-rows="moons"><thead><tr><th>Name</th><th>Days between full moons</th><th>A day with a full moon</th><th></th></tr></thead><tbody>
<?php foreach ($in['moons'] as $i => $m) { $moonRow($i, $m); } for ($n = count($in['moons']), $i = $n; $i < $n + 1; $i++) { $moonRow($i, []); } ?>
  </tbody></table></div>
  <h2>Years</h2>
  <label class="narrow">Text after the year <input name="suffix" value="<?= e($in['suffix']) ?>" maxlength="60" placeholder="DR"></label>
  <div class="row"><button>Save calendar</button> <a href="<?= url($here) ?>">Cancel</a></div>
</form>
<script src="<?= asset('calendar.js') ?>" defer></script>
