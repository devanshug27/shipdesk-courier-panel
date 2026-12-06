<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Error <?= (int) ($code ?? 500) ?></title><link rel="stylesheet" href="<?= e(asset('app.css')) ?>"></head>
<body><div class="login-wrap"><div class="login-card" style="text-align:center">
<h1><?= (int) ($code ?? 500) ?></h1>
<p><?= (int) ($code ?? 500) === 404 ? 'Page not found.' : 'Something went wrong.' ?></p>
<?php if (!empty($message)): ?><pre class="small muted" style="white-space:pre-wrap;text-align:left"><?= e($message) ?></pre><?php endif; ?>
<a class="btn primary" href="<?= e(url('/')) ?>">Dashboard</a></div></div></body></html>
