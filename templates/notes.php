<?php use DjevelLama\Notes\Types;
$address = "/{$ctx['path']}/type/$type"; $fields = $list['fields']; $many = count(array_unique(array_column($fields, 'system'))) > 1;
// Who can see a note, for those who decide it.
$mark = function (array $n) use ($status, $looks, $ctx): string {
    $to = $status[$n['uid']] ?? null;
    return match (true) {
        $ctx['is_world'] => $to ? '<span class="mark is-revealed to-everyone">Public</span>' : '',
        $ctx['can_reveal'] => '<span class="mark ' . ($looks[$n['uid']] ?? 'is-hidden') . '">' . ($to ? 'Revealed to ' . e($to) : 'Hidden') . '</span>',
        default => '',
    };
};
$choices = function (string $chosen) use ($fields, $many): string {
    $h = '';
    $system = null;
    foreach ($fields as $k => $f) {
        if ($many && $f['system'] !== $system) {
            $h .= ($system === null ? '' : '</optgroup>') . '<optgroup label="' . e($system = $f['system']) . '">';
        }
        $h .= '<option value="' . e($k) . '"' . ($k === $chosen ? ' selected' : '') . '>' . e($f['name']) . '</option>';
    }
    return $h . ($system === null ? '' : '</optgroup>');
};
?>
<?php if (isset($ctx['campaign'])): ?><nav class="path" aria-label="Library"><ol><li><a href="<?= url("/{$ctx['path']}") ?>"><?= e($ctx['name']) ?></a></li></ol></nav><?php endif ?>
<div class="head"><h1><?= e($title) ?></h1>
<?php if ($ctx['can_edit']): ?><a class="button" href="<?= url("/{$ctx['path']}/new?type=$type") ?>">New <?= e(Types::singular($type)) ?></a><?php endif ?></div>
<?php $sifted = $list['columns'] || $list['tagged']; if ($fields || $list['tags']): ?>
<details class="sift"<?= $sifted ? ' open' : '' ?>><summary><?= $fields ? 'Sort and filter' : 'Filter' ?></summary>
<form action="<?= url($address) ?>">
  <?php if ($list['tags']): ?><fieldset class="tag-picks"><legend>Tags</legend><?php foreach ($list['tags'] as $k => $t): ?><label><input type="checkbox" name="tag[]" value="<?= e($k) ?>"<?= in_array((string) $k, $list['tagged'], true) ? ' checked' : '' ?>> <?= e($t['name']) ?> <span class="quiet"><?= $t['notes'] ?><span class="unseen"> <?= $t['notes'] === 1 ? 'note' : 'notes' ?></span></span></label><?php endforeach ?><small>With more than one, a note must have them all.</small></fieldset><?php endif ?>
  <?php if ($fields): for ($i = 0; $i < min(4, count($list['rows']) + 1); $i++): $r = $list['rows'][$i] ?? ['field' => '', 'from' => '', 'to' => '', 'has' => '']; ?>
  <fieldset><legend class="unseen">Filter <?= $i + 1 ?></legend>
    <label class="which">Field <select name="field[<?= $i ?>]"><option value="">Choose a field</option><?= $choices($r['field']) ?></select></label>
    <label class="number">At least <input name="from[<?= $i ?>]" value="<?= e($r['from']) ?>"></label>
    <label class="number">At most <input name="to[<?= $i ?>]" value="<?= e($r['to']) ?>"></label>
    <label class="words">Contains <input name="has[<?= $i ?>]" value="<?= e($r['has']) ?>"></label></fieldset>
  <?php endfor ?>
  <fieldset><legend class="unseen">Order</legend>
    <label class="which">Sort by <select name="sort"><option value="">Name</option><?= $choices($list['sort']) ?></select></label>
    <label class="check"><input type="checkbox" name="down" value="1"<?= $list['down'] ? ' checked' : '' ?>> Highest first</label></fieldset>
  <?php endif ?>
  <div class="row"><button>Show</button><?php if ($sifted): ?> <a href="<?= url($address) ?>">Show all</a><?php endif ?></div>
</form></details>
<?php endif ?>
<?php if (!$notes): ?>
<p><?= $list['all'] ? 'None of them match.' : ($ctx['viewer']->seesAll ? 'None yet.' : 'Nothing here has been revealed yet.') ?></p>
<?php else: if (count($notes) < $list['all']): ?><p class="quiet"><?= count($notes) ?> of <?= $list['all'] ?></p><?php endif;
if ($list['columns']): ?>
<div class="scroll"><table class="listing"><thead><tr><th>Name</th><?php foreach ($list['columns'] as $k): ?><th><?= e($fields[$k]['name']) ?></th><?php endforeach; if ($ctx['can_reveal']): ?><th>Who can see it</th><?php endif ?></tr></thead><tbody>
<?php foreach ($notes as $n): ?><tr><th scope="row"><a href="<?= url("/{$ctx['path']}/note/{$n['uid']}") ?>"><?= icon($n['type']) ?> <?= e($n['title']) ?></a></th><?php foreach ($list['columns'] as $k): ?><td><?= $show($list['values'][$n['uid']][$k]['value'] ?? '') ?></td><?php endforeach; if ($ctx['can_reveal']): ?><td class="notes"><?= $mark($n) ?></td><?php endif ?></tr>
<?php endforeach ?></tbody></table></div>
<?php else: ?>
<ul class="notes">
<?php foreach ($notes as $n): ?>
  <li><a href="<?= url("/{$ctx['path']}/note/{$n['uid']}") ?>"><?= icon($n['type']) ?> <?= e($n['title']) ?></a>
  <?= $mark($n) ?></li>
<?php endforeach ?>
</ul>
<?php endif; endif ?>
<?php if ($inLibraries): ?><section class="in-libraries"><h2>In rules libraries</h2><ul><?php foreach ($inLibraries as $l): ?><li><a href="<?= url("/{$l['path']}") ?>"><?= e($l['name']) ?></a> <?= $l['notes'] ?></li><?php endforeach ?></ul></section><?php endif ?>
