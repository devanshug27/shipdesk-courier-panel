<?php $active = is_active_shipment_status($s['status']); ?>
<div class="page-h"><div><h1><span class="mono"><?= e($s['awb']) ?></span> <?= badge($s['status']) ?></h1>
<p><?= e($courier['label'] ?? $s['courier_code']) ?> <?= ($courier['mode'] ?? 'mock') === 'live' ? '<span class="live-tag">LIVE</span>' : '<span class="mock-tag">MOCK</span>' ?> · Order <a href="<?= e(url('/orders/' . $order['id'])) ?>"><?= e($order['order_no']) ?></a><?= $s['lr_no'] ? ' · LR ' . e($s['lr_no']) : '' ?></p></div>
<div class="row tight no-print"><a class="btn" target="_blank" href="<?= e(url('/shipments/' . $s['id'] . '/label')) ?>">Print label</a>
<?php if ($active): ?><form method="post" action="<?= e(url('/shipments/' . $s['id'] . '/refresh')) ?>"><?= csrf_field() ?><button class="btn">⟳ Refresh tracking</button></form><?php endif; ?>
<?php if (in_array($s['status'], ['booked', 'pickup_scheduled'], true)): ?><form method="post" action="<?= e(url('/shipments/' . $s['id'] . '/cancel')) ?>" data-confirm="Cancel this shipment and refund the wallet?"><?= csrf_field() ?><button class="btn danger">Cancel</button></form><?php endif; ?></div></div>
<div class="grid g2">
<div class="card"><h2>Delivery</h2><dl class="kv"><dt>Consignee</dt><dd><?= e($order['consignee_name']) ?> · <?= e($order['phone']) ?></dd>
<dt>Address</dt><dd><?= e($order['address']) ?>, <?= e($order['city']) ?>, <?= e($order['state']) ?> - <?= e($order['pincode']) ?></dd>
<dt>Payment</dt><dd><?= e(strtoupper($order['payment_mode'])) ?><?= $order['payment_mode'] === 'cod' ? ' ' . e(money($order['cod_amount'])) : '' ?></dd>
<dt>EDD</dt><dd><?= e(fmt_d($s['expected_delivery'])) ?></dd><dt>Attempts</dt><dd><?= (int) $s['attempts'] ?></dd>
<?php if ($s['last_remark']): ?><dt>Last update</dt><dd><?= e($s['last_remark']) ?></dd><?php endif; ?></dl></div>
<div class="card"><h2>Charges</h2><dl class="kv"><dt>Charged weight</dt><dd><?= e((string) (float) $s['charged_weight']) ?> kg</dd>
<dt>Freight</dt><dd><?= e(money($s['freight'])) ?></dd><dt>COD charge</dt><dd><?= e(money($s['cod_charge'])) ?></dd><dt>Other</dt><dd><?= e(money($s['other_charges'])) ?></dd>
<dt>GST</dt><dd><?= e(money($s['gst'])) ?></dd><dt><b>Total</b></dt><dd><b><?= e(money($s['total_charge'])) ?></b></dd>
<?php if ((int) $s['rto_charged']): ?><dt>RTO charge</dt><dd><?= e(money($s['rto_charge'])) ?></dd><?php endif; ?>
<?php if ($cod): ?><dt>COD remit</dt><dd><?= e(money($cod['remit_amount'])) ?> <?= badge($cod['status']) ?><?= $cod['due_date'] ? ' · due ' . e(fmt_d($cod['due_date'])) : '' ?></dd><?php endif; ?></dl></div></div>
<?php if ($ndr): ?><div class="card flush"><div class="card-h"><h2 style="margin:0">NDR</h2></div><table class="tbl"><tbody><?php foreach ($ndr as $n): ?><tr><td>Attempt <?= (int) $n['attempt_no'] ?></td><td><?= e($n['reason']) ?></td><td><?= badge($n['status']) ?></td><td><?= e($n['action_note']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<div class="card"><h2>Tracking</h2><ul class="timeline">
<?php foreach ($events as $i => $ev): ?><li class="<?= $i === 0 ? 'first' : '' ?>"><b><?= e(status_label($ev['status'])) ?></b> <span class="muted small"><?= e(fmt_dt($ev['event_time'])) ?><?= $ev['location'] ? ' · ' . e($ev['location']) : '' ?></span><?= $ev['remark'] ? '<div class="small">' . e($ev['remark']) . '</div>' : '' ?></li><?php endforeach; ?>
<?php if (!$events): ?><li class="muted">No tracking updates yet.</li><?php endif; ?></ul></div>
