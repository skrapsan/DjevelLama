<?php
$here = "/c/{$ctx['slug']}/note/{$note['uid']}";
$groups = [[], []];
foreach ($found as $f) {
    $groups[(int) $f['linked']][] = $f;
}
$list = function (array $group) use ($ctx): void { ?>
<ul class="mentions">
<?php foreach ($group as $f): $ticked = $f['linked']; ?>
  <li><h3><a href="<?= url("/c/{$ctx['slug']}/note/{$f['note']['uid']}") ?>"><?= icon($f['note']['type'], true) ?> <?= e($f['note']['title']) ?></a></h3>
<?php foreach ($f['mentions'] as $m): $tick = !$ticked && $m['exact']; $ticked = $ticked || $tick; ?>
    <label><input type="checkbox" name="link[]" value="<?= e("{$f['note']['uid']}:{$f['hash']}:{$m['id']}") ?>"<?= $tick ? ' checked' : '' ?>> <span><?= $m['property'] === null ? '' : e($m['property']) . ': ' ?><?= e($m['before']) ?><mark><?= e($m['text']) ?></mark><?= e($m['after']) ?></span></label>
<?php endforeach ?></li>
<?php endforeach ?>
</ul>
<?php }; ?>
<h1>Missing links to <a href="<?= url($here) ?>"><?= e($note['title']) ?></a></h1>
<?php if (!$names): ?><p>Links with this title or its other names lead to another note, so there is nothing to look for.</p>
<?php else: ?>
<p>Places in other notes that mention <?= implode(' or ', array_map(fn ($n) => '“' . e($n) . '”', $names)) ?> without a link. Add <a href="<?= url("$here/edit") ?>">other names</a> to find more.</p>
<?php if (!$found): ?><p><?= $from > 0 || $next !== null ? 'Nothing was found in this part of your notes.' : 'Nothing was found.' ?></p>
<?php else: ?>
<form method="post" action="<?= url("$here/mentions") ?>"><?= csrf() ?><input type="hidden" name="from" value="<?= (int) $from ?>">
<p class="quiet">The first mention in each note is ticked if it is written the same way. Players still only see links to notes that are revealed to them.<?php if ($note['campaign_id'] !== null): ?> This note belongs to this campaign only, so other campaigns cannot open the link.<?php endif ?></p>
<div class="row"><button>Make links</button> <button type="button" class="second" data-tick="1" hidden>Tick all</button> <button type="button" class="second" data-tick="" hidden>Tick none</button></div>
<?php if ($groups[0]) { $list($groups[0]); } else { ?><p>Every note found here already has a link.</p><?php } ?>
<?php if ($groups[1]): ?><details<?= $groups[0] ? '' : ' open' ?>><summary><?= count($groups[1]) === 1 ? 'One note has' : count($groups[1]) . ' notes have' ?> a link already, and more mentions</summary><?php $list($groups[1]) ?></details><?php endif ?>
</form>
<?php endif ?>
<?php if ($from > 0 || $next !== null): ?><nav class="row" aria-label="More notes"><?php if ($from > 0): $back = max(0, $from - DjevelLama\Notes\Mentions::NOTES); ?><a href="<?= url("$here/mentions" . ($back ? "?from=$back" : '')) ?>">Earlier notes</a><?php endif ?> <?php if ($next !== null): ?><a href="<?= url("$here/mentions?from=$next") ?>">Look through more notes</a><?php endif ?></nav><?php endif ?>
<?php endif ?>
