<?php // The opponents of an encounter, for game masters. $foes is from ShowsNotes::opponents().
$n = fn (float $x): string => rtrim(rtrim(number_format($x, 2), '0'), '.');
$systems = count(array_unique(array_column($foes['columns'], 'system'))) > 1; ?>
<section class="foes"><h2>Opponents</h2>
<div class="scroll"><table><thead><tr><th class="count">Count</th><th>Name</th><?php foreach ($foes['columns'] as $c): ?><th class="count"><?= e($c['name']) ?><?php if ($systems): ?> <small><?= e($c['system']) ?></small><?php endif ?></th><?php endforeach ?></tr></thead><tbody>
<?php foreach ($foes['rows'] as $r): ?><tr><td class="count"><?= $r['count'] ?></td><th scope="row"><?php if ($r['url'] !== ''): ?><a href="<?= e($r['url']) ?>"<?= $r['note'] ? '' : ' class="wikilink missing"' ?>><?= $r['note'] ? icon($r['note']['type'], true) . ' ' : '' ?><?= e($r['name']) ?></a><?php else: ?><?= e($r['name']) ?><?php endif ?></th>
<?php foreach ($foes['columns'] as $k => $c): $v = $r['numbers'][$k] ?? null; ?><td class="count"><?= $v === null ? '<span class="quiet">–</span>' : $n($v) ?></td><?php endforeach ?></tr>
<?php endforeach ?></tbody>
<tfoot><tr><td class="count"><?= array_sum(array_column($foes['rows'], 'count')) ?></td><th scope="row">In all</th><?php foreach ($foes['columns'] as $c): ?><td class="count"><?= $n($c['total']) ?><?php if ($c['without']): ?> <small><?= $c['without'] ?> not counted</small><?php endif ?></td><?php endforeach ?></tr></tfoot></table></div>
<small>Only game masters see this list.</small></section>
