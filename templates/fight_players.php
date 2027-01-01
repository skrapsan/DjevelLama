<h1>Initiative</h1>
<div class="fight-live" data-live="<?= url("/{$ctx['path']}/fight/now") ?>" data-key="<?= e($key) ?>"><?= $order ?></div>
<p class="fight-none quiet">No fight is going on. The turn order appears here when your game master starts one.</p>
<p class="unseen" role="status" data-say></p>
<noscript><p><a href="<?= url("/{$ctx['path']}/fight") ?>">See whose turn it is now</a></p></noscript>
