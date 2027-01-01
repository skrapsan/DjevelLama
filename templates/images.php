<?php use DjevelLama\Controllers\ImageController; ?>
<h1>Images</h1>
<p>Show a picture in a note by writing its code, such as <code>![[tavern.jpg]]</code>. Players can only open a picture once a note or passage that shows it has been revealed to them.</p>
<form method="post" enctype="multipart/form-data" class="stack narrow upload" action="<?= url("/{$ctx['path']}/images") ?>" data-max="<?= $maxBytes ?>"><?= csrf() ?>
  <label>Picture <input type="file" name="image" accept="image/jpeg,image/png,image/gif,image/webp" required><small>JPEG, PNG, GIF or WebP, up to <?= e(ImageController::megabytes($maxBytes)) ?>. Details such as where a photo was taken are removed.</small></label>
  <?php if (!$ctx['is_world']): ?><label>Belongs to <select name="scope"><option value="world">The world, for all its campaigns</option><option value="campaign">This campaign only</option></select></label><?php endif ?>
  <button>Add picture</button>
</form>
<?php if ($images): ?>
<ul class="gallery">
<?php foreach ($images as $i): $src = url("/{$ctx['path']}/image/{$i['uid']}"); ?>
  <li>
    <a href="<?= $src ?>"><img src="<?= $src ?>" alt="" width="<?= (int) $i['width'] ?>" height="<?= (int) $i['height'] ?>" loading="lazy"></a>
    <input readonly value="![[<?= e($i['name']) ?>]]" aria-label="Code for <?= e($i['name']) ?>" data-select>
    <p><?php if ($i['uses']): ?>Shown in <?php $n = 0; foreach ($i['uses'] as $u): ?><?= $n++ ? ', ' : '' ?><a href="<?= url("/{$ctx['path']}/note/{$u['uid']}") ?>"><?= e($u['title']) ?></a><?php endforeach ?><?php else: ?>Not used <?= $ctx['is_library'] ? 'yet' : ($ctx['is_world'] ? 'in this world\'s own notes' : ($i['campaign_id'] === null ? 'in this campaign' : 'yet')) ?><?php endif ?></p>
    <details class="danger"><summary>Delete</summary><form method="post" action="<?= url("/{$ctx['path']}/image/{$i['uid']}/delete") ?>"><?= csrf() ?>
      <p>Notes that show it will have a gap<?= $i['campaign_id'] === null && !$ctx['is_library'] ? ', also in other campaigns in ' . e($ctx['world_name']) : '' ?>.</p><button>Delete picture</button></form></details>
  </li>
<?php endforeach ?>
</ul>
<?php endif ?>
