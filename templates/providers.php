<?php /** Buttons for logging in with other services. $query is added to the address. */ if ($providers): ?>
<div class="providers">
<?php foreach ($providers as $id => $name): ?><a class="button second" href="<?= url("/login/$id" . ($query ?? '')) ?>">Continue with <?= e($name) ?></a>
<?php endforeach ?></div>
<?php endif ?>
