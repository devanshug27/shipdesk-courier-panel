<!doctype html><html><head><meta charset="utf-8"><title>Label <?= e($s['awb']) ?></title>
<style>body{font:13px Arial,sans-serif;margin:0;padding:10px}.l{width:100mm;border:2px solid #000;padding:8px;margin:auto}
.r{display:flex;justify-content:space-between;gap:8px;border-bottom:1px solid #000;padding:5px 0}.r:last-child{border:0}h2{margin:0;font-size:16px}
.awb{font:700 22px monospace;letter-spacing:2px;text-align:center;padding:8px 0;border-bottom:1px solid #000}.big{font-size:18px;font-weight:700}
@media print{.np{display:none}}</style></head><body>
<p class="np"><button onclick="window.print()">Print</button></p>
<div class="l"><div class="r"><h2><?= e($courierLabel) ?></h2><b><?= e(strtoupper($order['payment_mode'])) ?><?= $order['payment_mode'] === 'cod' ? ' ' . e(money($order['cod_amount'])) : '' ?></b></div>
<div class="awb"><?= e($s['awb']) ?><?= $s['lr_no'] ? '<div style="font-size:13px">LR ' . e($s['lr_no']) . '</div>' : '' ?></div>
<div class="r"><div><b>Deliver to:</b><br><?= e($order['consignee_name']) ?><br><?= e($order['address']) ?><br><?= e($order['city']) ?>, <?= e($order['state']) ?><div class="big"><?= e($order['pincode']) ?></div>Ph: <?= e($order['phone']) ?></div></div>
<div class="r"><div><b>Order:</b> <?= e($order['order_no']) ?><br><b>Wt:</b> <?= e((string) (float) $s['charged_weight']) ?> kg · <b>Boxes:</b> <?= (int) array_sum(array_column($boxes, 'qty')) ?></div><div><b>Value:</b> <?= e(money($order['invoice_value'])) ?></div></div>
<div class="r"><div><b>Return / Pickup:</b><br><?= e($wh['name'] ?? '') ?>, <?= e($wh['address'] ?? '') ?>, <?= e($wh['city'] ?? '') ?> - <?= e($wh['pincode'] ?? '') ?><br>Ph: <?= e($wh['phone'] ?? '') ?></div></div>
<div class="r"><div style="font-size:11px"><?php foreach ($items as $i): ?><?= e($i['name']) ?> × <?= (int) $i['qty'] ?>; <?php endforeach; ?></div></div></div></body></html>
