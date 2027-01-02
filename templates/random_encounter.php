<?php use DjevelLama\Tables\{Defaults, Mix}; $at = "/{$ctx['path']}/tables";
$again = fn (string $what, string $label): string => '<button class="again" name="roll" value="' . e($what) . '" title="Roll again" aria-label="Roll ' . e($label) . ' again">' . icon('dice') . '</button>';
$field = function (string $id) use ($in, $again): void { $label = Defaults::label($id); ?>
<div class="<?= in_array($id, ['encounter-goal', 'mix'], true) ? 'long' : '' ?>"><label for="r-<?= $id ?>"><?= $label ?></label><input id="r-<?= $id ?>" name="<?= $id ?>" value="<?= e($in[$id]) ?>" maxlength="1000" autocomplete="off"><?= $again($id, lcfirst($label)) ?></div>
<?php }; ?>
<nav class="path" aria-label="Path"><ol><li><a href="<?= url($at) ?>">Randomizer</a></li></ol></nav>
<h1>Random encounter</h1>
<form method="post" class="random" action="<?= url("$at/encounter") ?>" data-random><?= csrf() ?>
  <button name="roll" value="none" class="unseen" tabindex="-1" aria-hidden="true">Keep</button>
  <?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
  <div class="row random-bar"><button name="roll" value="all"><?= icon('dice') ?> Roll a new encounter</button> <button name="action" value="save" class="second">Save as a note</button></div>
  <fieldset><legend>Who it is for</legend><div class="row">
    <label>Players <input type="number" name="players" value="<?= e($in['players']) ?>" min="1" max="20"></label>
    <label>Level from <input name="from" value="<?= e($in['from']) ?>" size="4" inputmode="decimal"></label>
    <label>to <input name="to" value="<?= e($in['to']) ?>" size="4" inputmode="decimal"></label>
    <label>Only with the tag <input name="tag" value="<?= e($in['tag']) ?>" list="foe-tags" autocomplete="off"></label><datalist id="foe-tags"><?php foreach ($tags as $t): ?><option value="<?= e($t) ?>"><?php endforeach ?></datalist></div>
    <p class="quiet"><?= $fits === 1 ? 'One opponent fits' : "$fits opponents fit" ?>. Changes here count the next time you roll monsters. Level is the level or challenge rating of an opponent.</p></fieldset>
  <fieldset><legend>The scene</legend><div class="rolls"><?php foreach (['encounter-goal', 'blockers', 'elevation', 'terrain'] as $id) { $field($id); } ?></div></fieldset>
  <fieldset><legend>Monsters</legend><div class="rolls"><?php $field('mix') ?></div>
    <?php foreach ($in['foes'] as $i => $f): $kind = Mix::KINDS[$f['kind']]; ?><div class="foe-roll"><input type="hidden" name="kind[]" value="<?= e($f['kind']) ?>">
      <label>Count <input type="number" name="foe_count[]" value="<?= e($f['count']) ?>" min="1" max="999"></label>
      <label><?= $kind ?> <input name="foe[]" value="<?= e($f['name']) ?>" maxlength="150" list="foes-known" autocomplete="off" placeholder="Choose one"></label><?= $again("foe-$i", lcfirst($kind)) ?></div><?php endforeach ?>
    <datalist id="foes-known"><?php foreach ($pool as $o): ?><option value="<?= e($o['title']) ?>"><?php endforeach ?></datalist>
    <?php if ($in['foes']): ?><button name="roll" value="foes" class="second">Roll all monsters again</button><?php endif ?>
    <details class="more"<?= $pool ? '' : ' open' ?>><summary>How monsters are chosen</summary>
      <p>They are your own opponents, in the campaign, the world and its rules libraries. Give an opponent the tag <strong>solo</strong>, <strong>elite</strong>, <strong>standard</strong> or <strong>minion</strong> to say what kind it is. In Draw Steel, the field Organization does the same. An opponent without a kind counts as standard if it has statistics. Those with the tag <strong>npc</strong> and no kind are left out.</p>
      <?php if (!$pool): ?><p>There are none yet. <a href="<?= url("/{$ctx['path']}/new?type=opponent") ?>">Write your first opponent</a>.</p><?php endif ?></details></fieldset>
  <?php if ($blocks): ?><section class="blocks"><h2>Statistics</h2>
    <?php foreach ($blocks as $b): ?><article><h3><a href="<?= url($b['url']) ?>"><?= e($b['title']) ?></a></h3>
      <?php if (!$b['systems']): ?><p class="quiet">No statistics are filled in.</p><?php endif ?>
      <?php foreach ($b['systems'] as $system => $groups): ?><div class="stats"><?php if (count($b['systems']) > 1): ?><h4><?= e($system) ?></h4><?php endif ?><?php foreach ($groups as $g): ?><dl><?php foreach ($g['fields'] as $k => $v): ?><div><dt><?= e($k) ?></dt> <dd><?= $v ?></dd></div><?php endforeach ?></dl><?php endforeach ?></div><?php endforeach ?></article><?php endforeach ?></section><?php endif ?>
  <label class="save-as">Title of the note <input name="title" value="<?= e($in['title']) ?>" maxlength="150" placeholder="<?= e($in['encounter-goal']) ?>"></label>
  <p class="quiet">You can write over anything. The note <?= $ctx['is_world'] ? 'belongs to the world' : 'belongs to this campaign only' ?>. An encounter can be printed with its opponents, and started in Initiative.</p>
</form>
