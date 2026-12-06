<div class="page-h"><div><h1>Orders</h1><p><?= (int) $total ?> orders</p></div>
<div class="row tight"><a class="btn" href="<?= e(url('/orders/import')) ?>">Bulk Import</a><a class="btn primary" href="<?= e(url('/orders/create')) ?>">+ New Order</a></div></div>
<div class="tabs">
<?php foreach (['new' => 'New', 'booked' => 'Booked', 'all' => 'All'] as $k => $l): ?>
<a class="<?= $tab === $k ? 'on' : '' ?>" href="<?= e(url('/orders?tab=' . $k)) ?>"><?= e($l) ?><span class="c"><?= (int) $counts[$k] ?></span></a>
<?php endforeach; ?></div>
<form class="filters" method="get"><input type="hidden" name="tab" value="<?= e($tab) ?>">
<div class="f"><input type="search" name="q" value="<?= e($q) ?>" placeholder="Order no / name / phone / AWB"></div>
<div class="f"><select name="boxes"><option value="">All orders</option><option value="single" <?= $boxesF === 'single' ? 'selected' : '' ?>>Single box</option><option value="multi" <?= $boxesF === 'multi' ? 'selected' : '' ?>>Multi box</option></select></div>
<button class="btn">Filter</button></form>
<div class="card flush"><div class="table-wrap"><table class="tbl"><thead><tr><th>Order</th><th>Consignee</th><th>Pincode</th><th>Boxes</th><th>Payment</th><th class="num">Weight</th><th>Status</th><th>AWB</th></tr></thead><tbody>
<?php foreach ($rows as $o): ?><tr>
<td><a href="<?= e(url('/orders/' . $o['id'])) ?>"><b><?= e($o['order_no']) ?></b></a><div class="small muted"><?= e(fmt_dt($o['created_at'])) ?></div></td>
<td><?= e($o['consignee_name']) ?><div class="small muted"><?= e($o['phone']) ?> · <?= e($o['city']) ?></div></td>
<td><?= e($o['pincode']) ?></td><td><?= $o['type'] === 'b2b' ? 'Multi' : 'Single' ?></td>
<td><?= e(strtoupper($o['payment_mode'])) ?><?= !empty($o['to_pay']) ? ' <span class="badge info">To-Pay</span>' : '' ?><?= $o['payment_mode'] === 'cod' ? '<div class="small">' . e(money($o['cod_amount'])) . '</div>' : '' ?></td>
<td class="num"><?= e(rtrim(rtrim(number_format((float) $o['dead_weight'], 3), '0'), '.')) ?> kg</td>
<td><?= badge($o['status']) ?></td>
<td><?php if ($o['awb']): ?><a class="mono" href="<?= e(url('/shipments/' . $o['shipment_id'])) ?>"><?= e($o['awb']) ?></a><div class="small muted"><?= e($o['courier_code']) ?></div><?php else: ?>—<?php endif; ?></td>
</tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="8" class="empty">No orders found.</td></tr><?php endif; ?></tbody></table></div></div>
<?php if ($pages > 1): ?><div class="pager"><?php for ($i = 1; $i <= $pages; $i++): ?><?= $i === $page ? '<span class="on">' . $i . '</span>' : '<a href="' . e(url('/orders?tab=' . $tab . '&q=' . urlencode($q) . '&type=' . $type . '&page=' . $i)) . '">' . $i . '</a>' ?><?php endfor; ?></div><?php endif; ?>
