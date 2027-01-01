<?php /** The picture of a campaign or a world, for the one who runs it. */ $what = $ctx['is_library'] ? 'library' : ($ctx['is_world'] ? 'world' : 'campaign'); ?>
<form method="post" action="<?= url("/{$ctx['path']}/picture") ?>" enctype="multipart/form-data" class="stack" id="picture" data-shrink="800"><?= csrf() ?>
  <h2>Picture</h2>
  <div class="picture"><?= cover(['id' => $ctx['is_world'] ? $ctx['world_id'] : $ctx['id']] + $ctx) ?><p>A logo or a picture for the <?= $what ?>. <?= $ctx['is_library'] ? 'Those who edit it can see it.' : ($ctx['is_world'] ? 'Members of its campaigns can see it, and so can anyone while the public wiki is on.' : 'Members can see it. So can anyone who opens the public wiki, once something in this campaign is revealed to everyone.') ?></p></div>
  <label><?= $ctx['picture'] === null ? 'Picture' : 'New picture' ?> <input type="file" name="image" accept="image/jpeg,image/png,image/webp" required><small>All of it is shown, whatever its shape. JPEG, PNG or WebP.</small></label>
  <noscript><p>Without JavaScript, the picture can be up to 1 MB.</p></noscript>
  <div class="row"><button><?= $ctx['picture'] === null ? 'Add picture' : 'Change picture' ?></button><?php if ($ctx['picture'] !== null): ?> <button name="action" value="remove" class="second" formnovalidate>Remove picture</button><?php endif ?></div>
</form>
