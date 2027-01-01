<?php // A rules library, as the members of a campaign see it.
use DjevelLama\Notes\Types; ?>
<div class="head"><h1><?= e($ctx['name']) ?></h1>
<?php if ($ctx['can_reveal'] && $ctx['edits_library']): ?><a class="button second" href="<?= url("/w/{$ctx['world_slug']}") ?>">Edit the library</a><?php endif ?></div>
<p class="lead">Rules used in <?= e($ctx['campaign']['name']) ?>.</p>
<?php if (!$counts): ?><p><?= $ctx['viewer']->seesAll ? 'Nothing has been written in this library yet.' : 'Nothing here has been revealed yet.' ?></p>
<?php else: ?><ul class="notes"><?php foreach ($counts as $t => $n): ?><li><a href="<?= url("/{$ctx['path']}/type/$t") ?>"><?= icon($t) ?> <?= e(Types::plural($t)) ?></a>
  <span><?= $n ?><?php if ($ctx['can_reveal']): ?>, <?= in_array($t, $ctx['open_types'], true) ? 'open to players' : 'hidden until revealed' ?><?php endif ?></span></li><?php endforeach ?></ul><?php endif ?>
<?php if ($ctx['can_reveal'] && $ctx['role'] === 'gm'): ?><p><a href="<?= url("/{$ctx['campaign']['path']}/rules") ?>">Choose what players can read</a></p><?php endif ?>
