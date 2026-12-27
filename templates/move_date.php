<div class="move-date">
  <form method="post" action="<?= url("/c/{$ctx['slug']}/date") ?>"><?= csrf() ?><input type="hidden" name="back" value="<?= e($back) ?>">
    <button name="by" value="1">Next day</button>
    <?php if (count($calendar->weekdays) > 1): ?><button name="by" value="<?= count($calendar->weekdays) ?>">Next week</button><?php endif ?></form>
  <form method="post" action="<?= url("/c/{$ctx['slug']}/date") ?>"><?= csrf() ?><input type="hidden" name="back" value="<?= e($back) ?>">
    <label>Move <input name="days" inputmode="text" size="5" value="1" aria-describedby="move-help"> days</label> <button class="second">Move</button>
    <small id="move-help">Use a minus to go back.</small></form>
</div>
