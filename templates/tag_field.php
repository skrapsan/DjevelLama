<?php // The tags of a note or a template, with buttons for the standard ones of each of $tagTypes. $about explains the field.
use DjevelLama\Notes\StandardTags; ?>
<div class="field tag-field"><label>Tags <input name="tags" value="<?= e($in['tags']) ?>"><small><?= $about ?></small></label>
<?php foreach ($tagTypes as $t): if ($tags = StandardTags::for($t)): ?><div class="tag-choices" role="group" aria-label="Standard tags" <?= count($tagTypes) > 1 ? 'data-only' : 'data-for' ?>="<?= $t ?>" hidden><?php foreach ($tags as $tag): ?><button type="button" class="second" aria-pressed="false"><?= e($tag) ?></button><?php endforeach ?></div><?php endif; endforeach ?></div>
