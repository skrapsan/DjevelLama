<div class="narrow">
<h1>Confirm your email address</h1>
<p>Use <strong><?= e($link['email']) ?></strong> for the account <strong><?= e($link['username']) ?></strong>?</p>
<p>If this is not your account, close this page.</p>
<form method="post"><?= csrf() ?><button>Confirm</button></form>
</div>
