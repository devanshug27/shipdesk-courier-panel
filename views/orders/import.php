<div class="page-h"><div><h1>Bulk Order Import</h1><p>Create many orders at once from a CSV</p></div><a class="btn" href="<?= e(url('/orders/import/sample')) ?>">Sample CSV</a></div>
<?php if ($result): ?><div class="alert <?= $result['errors'] ? 'warn' : 'success' ?>"><?= (int) $result['created'] ?> orders created<?= $result['errors'] ? ', ' . count($result['errors']) . ' rows had errors.' : '.' ?></div>
<?php if ($result['errors']): ?><div class="card"><h3>Errors</h3><ul><?php foreach ($result['errors'] as $er): ?><li><?= e(is_array($er) ? implode(': ', $er) : $er) ?></li><?php endforeach; ?></ul></div><?php endif; endif; ?>
<form class="card" method="post" enctype="multipart/form-data" action="<?= e(url('/orders/import')) ?>" style="max-width:520px"><?= csrf_field() ?>
<div class="f"><label class="l">CSV file (up to 2 MB)</label><input type="file" name="csv" accept=".csv" required></div>
<p class="hint">Each row = one order, one box. In "warehouse" enter the pickup location name (blank = default).</p>
<button class="btn primary">Import</button></form>
