<div class="page-h"><div><h1>Order <?= e($order['order_no']) ?> <?= badge($order['status']) ?></h1><p><?= e(strtoupper($order['payment_mode'])) ?><?= $order['payment_mode'] === 'cod' ? ' ' . e(money($order['cod_amount'])) : '' ?><?= !empty($order['to_pay']) ? ' · TO-PAY' : '' ?> · <?= e(fmt_dt($order['created_at'])) ?></p></div>
<?php if ($order['status'] === 'new'): ?><div class="row tight"><a class="btn" href="<?= e(url('/orders/' . $order['id'] . '/edit')) ?>">✎ Edit</a><form method="post" action="<?= e(url('/orders/' . $order['id'] . '/delete')) ?>" data-confirm="Delete this order?"><?= csrf_field() ?><button class="btn danger">Delete</button></form></div><?php endif; ?></div>
<div class="grid g2">
<div class="card"><h2>Consignee</h2><dl class="kv"><dt>Name</dt><dd><?= e($order['consignee_name']) ?><?= $order['consignee_company'] ? ' (' . e($order['consignee_company']) . ')' : '' ?></dd>
<dt>Phone</dt><dd><?= e($order['phone']) ?></dd><dt>Address</dt><dd><?= e($order['address']) ?>, <?= e($order['city']) ?>, <?= e($order['state']) ?> - <?= e($order['pincode']) ?></dd>
<?php if ($order['gstin']): ?><dt>GSTIN</dt><dd><?= e($order['gstin']) ?></dd><?php endif; ?></dl></div>
<div class="card"><h2>Pickup &amp; value</h2><dl class="kv"><dt>Pickup</dt><dd><?= e($wh['name'] ?? '') ?> (<?= e($wh['pincode'] ?? '') ?>)</dd>
<dt>Invoice value</dt><dd><?= e(money($order['invoice_value'])) ?></dd><dt>Dead weight</dt><dd><?= e((string) (float) $order['dead_weight']) ?> kg</dd>
<?php if ($order['ewaybill_no']): ?><dt>E-way bill</dt><dd><?= e($order['ewaybill_no']) ?></dd><?php endif; ?></dl></div></div>
<div class="grid g2">
<div class="card flush"><div class="card-h"><h2 style="margin:0">Boxes</h2></div><table class="tbl"><thead><tr><th>Qty</th><th>L×B×H (cm)</th><th class="num">Weight</th></tr></thead><tbody>
<?php foreach ($boxes as $b): ?><tr><td><?= (int) $b['qty'] ?></td><td><?= e((string) (float) $b['length']) ?> × <?= e((string) (float) $b['width']) ?> × <?= e((string) (float) $b['height']) ?></td><td class="num"><?= e((string) (float) $b['weight']) ?> kg</td></tr><?php endforeach; ?></tbody></table></div>
<div class="card flush"><div class="card-h"><h2 style="margin:0">Products</h2></div><table class="tbl"><thead><tr><th>Product</th><th>Qty</th><th class="num">Price</th></tr></thead><tbody>
<?php foreach ($items as $i): ?><tr><td><?= e($i['name']) ?><div class="small muted"><?= e(trim(($i['sku'] ?? '') . ' ' . ($i['hsn'] ? 'HSN ' . $i['hsn'] : ''))) ?></div></td><td><?= (int) $i['qty'] ?></td><td class="num"><?= e(money($i['price'])) ?></td></tr><?php endforeach; ?>
<?php if (!$items): ?><tr><td colspan="3" class="empty">No products.</td></tr><?php endif; ?></tbody></table></div></div>
<?php if ($shipment): ?>
<div class="card"><h2>Shipment</h2><p><a class="mono" href="<?= e(url('/shipments/' . $shipment['id'])) ?>"><b><?= e($shipment['awb']) ?></b></a> · <?= e($labels[$shipment['courier_code']] ?? $shipment['courier_code']) ?> · <?= badge($shipment['status']) ?> · <?= e(money($shipment['total_charge'])) ?></p></div>
<?php endif; ?>
<?php if ($rates !== null): ?>
<div class="card"><h2>Choose courier &amp; book</h2>
<p class="muted">Zone <b><?= e($rates['zone']) ?></b> · Wallet <?= e(money($balance)) ?></p>
<?php if (!$rates['options']): ?><div class="alert warn">No courier available. See the reasons below.</div><?php endif; ?>
<form method="post" action="<?= e(url('/orders/' . $order['id'] . '/book')) ?>"><?= csrf_field() ?>
<?php foreach ($rates['options'] as $o): ?>
<label class="opt<?= $o['recommended'] ? ' rec' : '' ?>"><input type="radio" name="courier" value="<?= e($o['code']) ?>" <?= $o['recommended'] ? 'checked' : '' ?> <?= !$o['bookable'] ? 'disabled' : '' ?>>
<div class="grow"><b><?= e($o['label']) ?></b> <?= $o['mock'] ? '<span class="mock-tag">MOCK</span>' : '<span class="live-tag">LIVE</span>' ?><?= $o['recommended'] ? ' <span class="badge ok">Recommended</span>' : '' ?><?= $o['preferred'] ? ' <span class="badge info">Rule</span>' : '' ?><?= !$o['bookable'] ? ' <span class="badge warn">Quote only</span>' : '' ?><?= !empty($o['topay_pending']) ? ' <span class="badge info">To-Pay charge pending</span>' : '' ?>
<div class="small muted"><?= $o['per_box'] && $o['boxes'] > 1 ? $o['boxes'] . ' boxes, each charged separately · ' : '' ?>Charged wt <?= e((string) $o['weights']['chargeable']) ?> kg · TAT ~<?= (int) $o['quote']['tat_days'] ?> days · Freight <?= e(money($o['quote']['freight'])) ?> + COD <?= e(money($o['quote']['cod'])) ?> + fuel/other <?= e(money($o['quote']['fuel'] + $o['quote']['other'])) ?> + GST <?= e(money($o['quote']['gst'])) ?></div></div>
<div class="price"><?= e(money($o['quote']['total'])) ?></div></label>
<?php endforeach; ?>
<?php if ($rates['options']): ?><button class="btn primary">Book</button><?php endif; ?></form>
<?php if ($rates['rejected']): ?><details style="margin-top:12px"><summary class="muted">Unavailable (<?= count($rates['rejected']) ?>)</summary><ul class="small"><?php foreach ($rates['rejected'] as $x): ?><li><b><?= e($x['label']) ?></b>: <?= e($x['reason']) ?></li><?php endforeach; ?></ul></details><?php endif; ?></div>
<?php endif; ?>
<?php if (count($history) > 1 || ($history && !$shipment)): ?><div class="card flush"><div class="card-h"><h2 style="margin:0">Shipment history</h2></div><table class="tbl"><tbody>
<?php foreach ($history as $h): ?><tr><td class="mono"><a href="<?= e(url('/shipments/' . $h['id'])) ?>"><?= e($h['awb']) ?></a></td><td><?= e($labels[$h['courier_code']] ?? $h['courier_code']) ?></td><td><?= badge($h['status']) ?></td><td><?= e(fmt_dt($h['created_at'])) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
