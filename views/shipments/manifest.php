<!doctype html><html><head><meta charset="utf-8"><title>Pickup Manifest <?= e($date) ?></title>
<style>body{font:13px Arial,sans-serif;padding:16px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #444;padding:5px 7px;text-align:left}th{background:#eee}h2{margin:18px 0 6px}.sig{margin-top:40px;display:flex;justify-content:space-between}@media print{.np{display:none}}</style></head><body>
<p class="np"><button onclick="window.print()">Print</button></p><h1>Pickup Manifest · <?= e(fmt_d($date)) ?></h1>
<?php $by = []; foreach ($rows as $r) { $by[$r['courier_code']][] = $r; } ?>
<?php foreach ($by as $code => $list): ?><h2><?= e($labels[$code] ?? $code) ?> — <?= count($list) ?> shipments</h2>
<table><thead><tr><th>#</th><th>AWB</th><th>Order</th><th>Consignee</th><th>Pincode</th><th>Pay</th><th>COD ₹</th><th>Wt (kg)</th></tr></thead><tbody>
<?php foreach ($list as $n => $r): ?><tr><td><?= $n + 1 ?></td><td><?= e($r['awb']) ?></td><td><?= e($r['order_no']) ?></td><td><?= e($r['consignee_name']) ?></td><td><?= e($r['pincode']) ?></td><td><?= e(strtoupper($r['payment_mode'])) ?></td><td><?= $r['payment_mode'] === 'cod' ? e(money($r['cod_amount'])) : '-' ?></td><td><?= e((string) (float) $r['charged_weight']) ?></td></tr><?php endforeach; ?></tbody></table>
<div class="sig"><span>Dispatcher sign: ________</span><span>Courier executive sign: ________</span></div><?php endforeach; ?>
<?php if (!$rows): ?><p>No shipments found.</p><?php endif; ?></body></html>
