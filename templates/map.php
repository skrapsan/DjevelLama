<?php $edit = $ctx['can_edit']; $base = "/c/{$ctx['slug']}/note/{$note['uid']}/pin"; ?>
<section class="map-box" aria-label="Map">
  <div class="map-tools" hidden>
    <button type="button" data-zoom="in" aria-label="Zoom in">+</button><button type="button" data-zoom="out" aria-label="Zoom out">&minus;</button>
    <button type="button" data-zoom="fit">Whole map</button><button type="button" data-full>Full screen</button>
    <?php if ($edit): ?><button type="button" data-edit aria-pressed="false">Edit pins</button><?php endif ?>
  </div>
  <div class="map" data-uid="<?= e($note['uid']) ?>" data-ratio="<?= $map['width'] / $map['height'] ?>" data-width="<?= $map['width'] ?>">
  <div class="stage">
    <img src="<?= e($map['src']) ?>" alt="" width="<?= $map['width'] ?>" height="<?= $map['height'] ?>">
    <svg class="pins" width="100%" height="100%" role="group" aria-label="Pins">
    <?php foreach ($map['pins'] as $id => $p): $tag = $p['url'] ? 'a' : 'g'; ?>
      <<?= $tag ?> id="<?= $id ?>" class="pin <?= $p['state'] ?>"<?php if ($p['url']): ?> href="<?= e($p['url']) ?>"<?php endif ?><?php if ($edit): ?> data-id="<?= $id ?>" data-note="<?= e($p['choice']) ?>" data-name="<?= e($p['note']) ?>" data-label="<?= e($p['label']) ?>" data-to="<?= $p['to'] === null ? 'open' : implode(',', $p['to']) ?>"<?php endif ?>><svg x="<?= $p['x'] ?>%" y="<?= $p['y'] ?>%" overflow="visible"><title><?= e($p['title']) ?><?= $p['state'] === 'is-hidden' ? ' (hidden from players)' : '' ?></title>
        <path d="M0 0C-3-8-14-13-14-24a14 14 0 0 1 28 0C14-13 3-8 0 0z"/>
        <?php if ($p['type']): ?><use href="<?= asset('icons.svg') ?>#<?= e($p['type']) ?>" x="-9" y="-33" width="18" height="18"/><?php else: ?><circle cy="-24" r="4"/><?php endif ?>
        <text y="16"><?= e($p['title']) ?></text></svg></<?= $tag ?>>
    <?php endforeach ?>
    </svg>
  </div>
  </div>
  <?php if ($edit): ?><p class="map-status quiet" role="status"></p><?php endif ?>
</section>
<?php if ($edit): ?>
<dialog class="pin-dialog" aria-labelledby="pin-heading"><form method="post" class="stack" data-action="<?= url($base) ?>"><h2 id="pin-heading">Pin</h2>
<?php $pin = ['x' => '', 'y' => '', 'note' => '', 'label' => '', 'hidden' => false]; $choice = ''; $to = []; require __DIR__ . '/pin_fields.php' ?>
  <div class="row"><button>Save pin</button> <button class="second" formnovalidate data-remove>Remove pin</button> <button type="button" class="second" data-cancel>Cancel</button></div></form></dialog>
<?php endif ?>
<script src="<?= asset('map.js') ?>" defer></script>
