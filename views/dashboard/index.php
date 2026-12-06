<div class="page-h"><div><h1>Dashboard</h1><p>Overview of the last 30 days</p></div>
<div><a class="btn primary" href="<?= e(url('/orders/create')) ?>">+ New Order</a></div></div>
<?php if ($lowBalance): ?><div class="alert error">Wallet balance is low: <?= e(money($balance)) ?> — <a href="<?= e(url('/finance/wallet')) ?>">Recharge</a></div><?php endif; ?>
<div class="grid g4" style="margin-bottom:18px">
  <div class="stat"><div class="l">Today's shipments</div><div class="v"><?= (int) $stats['today'] ?></div><div class="s">Yesterday: <?= (int) $stats['yesterday'] ?></div></div>
  <div class="stat"><div class="l">New orders (to be booked)</div><div class="v"><?= (int) $stats['new_orders'] ?></div><div class="s"><a href="<?= e(url('/orders?tab=new')) ?>">View</a></div></div>
  <div class="stat"><div class="l">Freight (30 days)</div><div class="v"><?= e(money($stats['spend30'])) ?></div><div class="s"><?= (int) $stats['total30'] ?> shipments</div></div>
  <div class="stat"><div class="l">Wallet</div><div class="v<?= $lowBalance ? '' : '' ?>"><?= e(money($balance)) ?></div></div>
  <div class="stat <?= $stats['open_ndr'] ? 'bad' : '' ?>"><div class="l">Open NDR</div><div class="v"><?= (int) $stats['open_ndr'] ?></div><div class="s"><a href="<?= e(url('/ndr')) ?>">Take action</a></div></div>
  <div class="stat"><div class="l">COD pending</div><div class="v"><?= e(money($stats['cod_pending'])) ?></div><div class="s">Due: <?= e(money($stats['cod_due'])) ?></div></div>
  <div class="stat <?= array_sum($sla) ? 'bad' : 'ok' ?>"><div class="l">SLA breaches</div><div class="v"><?= (int) array_sum($sla) ?></div><div class="s"><a href="<?= e(url('/sla')) ?>">Detail</a></div></div>
</div>
<div class="card"><h2>Shipment pipeline</h2><div class="pipe">
<?php foreach ($pipeline as $st => $c): ?><div class="p"><b><?= (int) $c ?></b><span><?= e(status_label($st)) ?></span></div><?php endforeach; ?>
<?php if (!$pipeline): ?><span class="muted">No shipments yet.</span><?php endif; ?></div></div>
<div class="grid g-side">
<div class="card flush"><div class="card-h"><h2 style="margin:0">Recent shipments</h2><a href="<?= e(url('/shipments')) ?>">View all</a></div>
<div class="table-wrap"><table class="tbl"><thead><tr><th>AWB</th><th>Order</th><th>Consignee</th><th>Courier</th><th>Status</th></tr></thead><tbody>
<?php foreach ($recent as $s): ?><tr><td><a class="mono" href="<?= e(url('/shipments/' . $s['id'])) ?>"><?= e($s['awb']) ?></a></td><td><?= e($s['order_no']) ?></td><td><?= e($s['consignee_name']) ?></td><td><?= e($labels[$s['courier_code']] ?? $s['courier_code']) ?></td><td><?= badge($s['status']) ?></td></tr><?php endforeach; ?>
<?php if (!$recent): ?><tr><td colspan="5" class="empty">No shipments.</td></tr><?php endif; ?></tbody></table></div></div>
<div class="card flush"><div class="card-h"><h2 style="margin:0">Courier performance</h2></div>
<div class="table-wrap"><table class="tbl"><thead><tr><th>Courier</th><th class="num">Total</th><th class="num">Deliv.</th><th class="num">RTO</th></tr></thead><tbody>
<?php foreach ($couriers as $c): ?><tr><td><?= e($labels[$c['courier_code']] ?? $c['courier_code']) ?></td><td class="num"><?= (int) $c['total'] ?></td><td class="num"><?= (int) $c['delivered'] ?></td><td class="num"><?= (int) $c['rto'] ?></td></tr><?php endforeach; ?>
<?php if (!$couriers): ?><tr><td colspan="4" class="empty">No data.</td></tr><?php endif; ?></tbody></table></div></div>
</div>
