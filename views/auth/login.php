<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Login · ShipDesk</title><link rel="stylesheet" href="<?= e(asset('app.css')) ?>"></head>
<body><div class="login-wrap"><form class="login-card" method="post" action="<?= e(url('/login')) ?>">
<h1>🚚 ShipDesk</h1><p class="muted">Courier panel · internal team only</p>
<?php foreach (flashes() as $f): ?><div class="alert <?= e($f['type']) ?>"><?= e($f['msg']) ?></div><?php endforeach; ?>
<?= csrf_field() ?>
<div class="f"><label class="l">Email</label><input type="email" name="email" value="<?= e($email ?? '') ?>" required autofocus></div>
<div class="f"><label class="l">Password</label><input type="password" name="password" required></div>
<button class="btn primary" style="width:100%;justify-content:center">Login</button>
</form></div></body></html>
