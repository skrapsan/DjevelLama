<?php
// The fields of a game system. $stat is 'open' for those above the text, or 'hidden' for those below it.
use DjevelLama\Controllers\NoteController; use DjevelLama\Notes\Reveals;
$named = count($stats['open'] + $stats['hidden']) > 1; $edits = $ctx['can_reveal'];
foreach ($stats[$stat] as $system => $groups): ?>
<div class="stats"><?php if ($named): ?><h3><?= e($system) ?></h3><?php endif ?>
<?php foreach ($groups as $g): if ($stat === 'hidden'): ?><section class="secret <?= $ctx['viewer']->seesAll ? Reveals::look($g['to']) : 'is-revealed' ?>"><header><h4><?= e($g['name']) ?></h4><?php if ($edits): ?><?= NoteController::revealControl($ctx, $note['uid'], $g['key'], $g['to']) ?><?php endif ?></header><?php endif ?>
<dl><?php foreach ($g['fields'] as $k => $v): ?><div><dt><?= e($k) ?></dt> <dd><?= $v ?></dd></div><?php endforeach ?></dl>
<?php if ($stat === 'hidden'): ?></section><?php endif; endforeach ?></div>
<?php endforeach; if ($stat === 'hidden' && $stats['rest']): ?>
<details class="stats"><summary>Written in fields that are not used here</summary><p class="quiet">Only game masters see these. They belong to another game system, or to a field that was removed or renamed.</p>
<?php foreach ($stats['rest'] as $system => $fields): ?><h3><?= e($system) ?></h3><dl><?php foreach ($fields as $k => $v): ?><div><dt><?= e($k) ?></dt> <dd><?= $v ?></dd></div><?php endforeach ?></dl><?php endforeach ?></details>
<?php endif ?>
