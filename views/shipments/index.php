<div class="page-h"><div><h1>Shipments</h1><p><?= (int) $total ?> shipments</p></div>
<div class="row tight"><a class="btn" id="manifest-btn" href="#" data-base="<?= e(url('/shipments/manifest')) ?>" target="_blank">Print manifest</a>
<form method="post" action="<?= e(url('/shipments/refresh-all')) ?>"><?= csrf_field() ?><button class="btn">⟳ Refresh all tracking</button></form></div></div>
<form class="filters" method="get">
<div class="f"><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="AWB / order / name / phone"></div>
<div class="f"><select name="status"><option value="">All statuses</option><?php foreach (['booked','pickup_scheduled','picked_up','in_transit','out_for_delivery','delivered','undelivered','rto_initiated','rto_in_transit','rto_delivered','cancelled'] as $s): ?><option value="<?= $s ?>" <?= $f['status'] === $s ? 'selected' : '' ?>><?= e(status_label($s)) ?></option><?php endforeach; ?></select></div>
<div class="f"><select name="courier"><option value="">All couriers</option><?php foreach ($couriers as $c): ?><option value="<?= e($c['code']) ?>" <?= $f['courier'] === $c['code'] ? 'selected' : '' ?>><?= e($c['label']) ?></option><?php endforeach; ?></select></div>
<div class="f"><select name="payment"><option value="">Prepaid + COD</option><option value="prepaid" <?= $f['payment'] === 'prepaid' ? 'selected' : '' ?>>Prepaid</option><option value="cod" <?= $f['payment'] === 'cod' ? 'selected' : '' ?>>COD</option></select></div>
<div class="f"><input type="date" name="from" value="<?= e($f['from']) ?>"></div><div class="f"><input type="date" name="to" value="<?= e($f['to']) ?>"></div>
<button class="btn">Filter</button></form>
<div class="card flush"><div class="table-wrap"><table class="tbl"><thead><tr><th><input type="checkbox" data-check-all=".row-check"></th><th>AWB</th><th>Order</th><th>Consignee</th><th>Courier</th><th>Status</th><th class="num">Charge</th><th>Booked</th></tr></thead><tbody>
<?php foreach ($rows as $s): ?><tr><td><input type="checkbox" class="row-check" value="<?= (int) $s['id'] ?>"></td>
<td><a class="mono" href="<?= e(url('/shipments/' . $s['id'])) ?>"><?= e($s['awb']) ?></a></td><td><?= e($s['order_no']) ?></td>
<td><?= e($s['consignee_name']) ?><div class="small muted"><?= e($s['city']) ?> <?= e($s['pincode']) ?> · <?= e(strtoupper($s['payment_mode'])) ?></div></td>
<td><?= e($s['courier_code']) ?></td><td><?= badge($s['status']) ?></td><td class="num"><?= e(money($s['total_charge'])) ?></td><td class="nowrap"><?= e(fmt_dt($s['created_at'])) ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="8" class="empty">No shipments.</td></tr><?php endif; ?></tbody></table></div></div>
<?php if ($pages > 1): ?><div class="pager"><?php for ($i = 1; $i <= $pages; $i++): ?><?= $i === $page ? '<span class="on">' . $i . '</span>' : '<a href="' . e(url('/shipments?' . http_build_query($f + ['page' => $i]))) . '">' . $i . '</a>' ?><?php endfor; ?></div><?php endif; ?>
