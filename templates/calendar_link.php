<h1>Link <?= e($note['title']) ?> to another calendar</h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<p>Choose one day and write it in both calendars. All other dates are worked out from that.</p>
<form method="post" class="stack" action="<?= url("/c/{$ctx['slug']}/note/{$note['uid']}/link") ?>"><?= csrf() ?><input type="hidden" name="hash" value="<?= e($in['hash']) ?>">
  <div class="date-fields">
    <fieldset><legend>This day in <?= e($note['title']) ?></legend>
      <input name="day" value="<?= e($in['day']) ?>" inputmode="numeric" size="3" placeholder="Day" aria-label="Day">
      <select name="month" aria-label="Month"><option value="">Month</option><?php foreach ($own->months as $i => $m): ?><option value="<?= $i + 1 ?>"<?= (string) ($i + 1) === (string) $in['month'] ? ' selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach ?></select>
      <input name="year" value="<?= e($in['year']) ?>" inputmode="text" size="6" placeholder="Year" aria-label="Year"></fieldset>
    <fieldset><legend>is the same day as</legend>
      <input name="other_day" value="<?= e($in['other_day']) ?>" inputmode="numeric" size="3" placeholder="Day" aria-label="Day in the other calendar">
      <select name="other_month" aria-label="Month in the other calendar"><option value="">Month</option><?php foreach ($others as $uid => $k): ?><optgroup label="<?= e($k['note']['title']) ?>"><?php foreach ($k['calendar']->months as $i => $m): $v = "$uid:" . ($i + 1); ?><option value="<?= e($v) ?>"<?= $v === $in['other_month'] ? ' selected' : '' ?>><?= e($m['name']) ?></option><?php endforeach ?></optgroup><?php endforeach ?></select>
      <input name="other_year" value="<?= e($in['other_year']) ?>" inputmode="text" size="6" placeholder="Year" aria-label="Year in the other calendar"></fieldset>
  </div>
  <div class="row"><button>Link the calendars</button><?php if ($exists): ?> <button name="action" value="remove" class="second">Remove the link</button><?php endif ?> <a href="<?= url("/c/{$ctx['slug']}/note/{$note['uid']}") ?>">Cancel</a></div>
</form>
