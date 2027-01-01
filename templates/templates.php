<?php use DjevelLama\Notes\Types; ?>
<h1>Templates</h1>
<p>A new note starts with the template for its type. They are shared by <?= $ctx['is_library'] ? 'everyone who edits' : 'every campaign in' ?> <?= e($ctx['world_name']) ?>. Changing one does not change notes you already have.</p>
<ul class="notes"><?php foreach ($templates as $k => $t): ?><li><a href="<?= url("/{$ctx['path']}/templates/$k") ?>"><?= icon($k) ?> <?= e(Types::plural($k)) ?></a>
  <small><?php if ($t['error']): ?><span class="error">This template cannot be read, so the built-in one is used.</span><?php elseif ($t['own']): ?>Your own<?php elseif ($t['body'] === ''): ?>Empty<?php else: ?>Built in<?php endif ?></small></li><?php endforeach ?></ul>
