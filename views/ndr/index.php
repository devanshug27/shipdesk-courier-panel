<div class="page-h"><div><h1>NDR / RTO</h1><p>Take action on failed deliveries</p></div></div>
<div class="tabs"><?php foreach (['open' => 'Action pending', 'reattempt' => 'Reattempt', 'rto' => 'RTO', 'resolved' => 'Resolved'] as $k => $l): ?><a class="<?= $tab === $k ? 'on' : '' ?>" href="<?= e(url('/ndr?tab=' . $k)) ?>"><?= e($l) ?><span class="c"><?= (int) ($counts[$k] ?? 0) ?></span></a><?php endforeach; ?></div>
<?php foreach ($rows as $n): ?><div class="card"><div class="card-h"><div><b class="mono"><?= e($n['awb']) ?></b> · <?= e($labels[$n['courier_code']] ?? $n['courier_code']) ?> · Order <?= e($n['order_no']) ?> · Attempt <?= (int) $n['attempt_no'] ?></div><?= badge($n['status']) ?></div>
<p><b><?= e($n['consignee_name']) ?></b> · <?= e($n['phone']) ?> · <?= e($n['address']) ?>, <?= e($n['city']) ?> <?= e($n['pincode']) ?><?= $n['payment_mode'] === 'cod' ? ' · COD ' . e(money($n['cod_amount'])) : '' ?></p>
<p class="muted">Reason: <?= e($n['reason']) ?> · <?= e(fmt_dt($n['created_at'])) ?></p>
<?php if ($n['action_note']): ?><p class="small">Note: <?= e($n['action_note']) ?></p><?php endif; ?>
<?php if ($n['status'] === 'open'): ?><form method="post" action="<?= e(url('/ndr/' . $n['id'] . '/action')) ?>"><?= csrf_field() ?><input type="hidden" name="tab" value="<?= e($tab) ?>">
<div class="row"><div class="f"><label class="l">New phone</label><input type="tel" name="new_phone"></div><div class="f"><label class="l">New address</label><input type="text" name="new_address"></div>
<div class="f"><label class="l">Reattempt date</label><input type="date" name="date"></div><div class="f"><label class="l">Note</label><input type="text" name="note"></div></div>
<div class="row tight"><button class="btn primary" name="action" value="reattempt">Request reattempt</button><button class="btn" name="action" value="update">Update details only</button>
<button class="btn danger" name="action" value="rto" onclick="return confirm('Mark as RTO? The RTO freight will be deducted from the wallet.')">Mark RTO</button></div></form><?php endif; ?></div><?php endforeach; ?>
<?php if (!$rows): ?><div class="card empty">No cases in this tab. 👍</div><?php endif; ?>
