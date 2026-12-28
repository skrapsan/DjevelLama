<div class="narrow">
<h1>Confirm your email address</h1>
<p>Ask for the account <strong><?= e($request['username']) ?></strong> with the address <strong><?= e($request['email']) ?></strong>?</p>
<p>If you did not ask for this, close this page.</p>
<form method="post"><?= csrf() ?><button>Confirm</button></form>
</div>
