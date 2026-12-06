<div class="page-h"><div><h1>Rate Calculator</h1><p>Compare rates across all couriers</p></div></div>
<?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
<form class="card" method="get" action="<?= e(url('/tools/rates')) ?>"><input type="hidden" name="go" value="1"><div class="row">
<div class="f"><label class="l">Pickup pincode</label><input type="text" name="from" maxlength="6" value="<?= e($in['from']) ?>"></div><div class="f"><label class="l">Delivery pincode</label><input type="text" name="to" maxlength="6" value="<?= e($in['to']) ?>"></div>
<div class="f"><label class="l">Payment</label><select name="payment"><?php foreach (['prepaid' => 'Prepaid', 'cod' => 'COD'] as $k => $l): ?><option value="<?= $k ?>" <?= $in['payment'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select><label class="chk"><input type="checkbox" name="to_pay" value="1" <?= $in['to_pay'] ? 'checked' : '' ?>> To-Pay</label></div>
<div class="f"><label class="l">Value / COD (₹)</label><input type="number" step="0.01" name="value" value="<?= e((string) $in['value']) ?>"></div></div>
<div class="card-h" style="margin-top:6px"><h3 style="margin:0">Boxes</h3><button type="button" class="btn sm" data-add="boxes">+ Add another box</button></div>
<div class="hint">One row = identical boxes (use Qty). Boxes with a different size or weight go in a separate row.</div>
<div data-rows="boxes" data-template="#tpl-box" data-prefill="<?= e(json_encode($in['boxes'])) ?>"></div>
<template id="tpl-box"><div class="box-row" data-row="box">
<div><label class="l">Qty</label><input type="number" min="1" name="boxes[__I__][qty]" value="1"></div>
<div><label class="l">L (cm)</label><input type="number" step="0.1" name="boxes[__I__][length]"></div>
<div><label class="l">B (cm)</label><input type="number" step="0.1" name="boxes[__I__][width]"></div>
<div><label class="l">H (cm)</label><input type="number" step="0.1" name="boxes[__I__][height]"></div>
<div><label class="l">Weight / box (kg)</label><input type="number" step="0.001" name="boxes[__I__][weight]"></div>
<button type="button" class="btn sm danger" data-remove>✕</button></div></template>
<button class="btn primary">Show rates</button></form>
<?php if ($res): ?><div class="card"><h2>Zone <?= e($res['zone']) ?> — <?= e($zones[$res['zone']] ?? '') ?></h2>
<p class="muted"><?= e($res['route'][0]['city']) ?>, <?= e($res['route'][0]['state']) ?> → <?= e($res['route'][1]['city']) ?>, <?= e($res['route'][1]['state']) ?><?= empty($res['route'][1]['exact']) ? ' (estimated — import the pincode directory)' : '' ?></p>
<?php foreach ($res['options'] as $o): ?><div class="opt<?= $o['recommended'] ? ' rec' : '' ?>"><div class="grow"><b><?= e($o['label']) ?></b> <?= $o['mock'] ? '<span class="mock-tag">MOCK</span>' : '' ?><?= $o['recommended'] ? ' <span class="badge ok">Best</span>' : '' ?><?= !$o['bookable'] ? ' <span class="badge warn">Quote only</span>' : '' ?><?= !empty($o['topay_pending']) ? ' <span class="badge info">To-Pay charge pending</span>' : '' ?>
<div class="small muted"><?= $o['per_box'] && $o['boxes'] > 1 ? $o['boxes'] . ' boxes, each charged separately · ' : '' ?>Chargeable <?= e((string) $o['weights']['chargeable']) ?> kg · TAT ~<?= (int) $o['quote']['tat_days'] ?> days · Freight <?= e(money($o['quote']['freight'])) ?> · COD <?= e(money($o['quote']['cod'])) ?> · GST <?= e(money($o['quote']['gst'])) ?></div></div><div class="price"><?= e(money($o['quote']['total'])) ?></div></div><?php endforeach; ?>
<?php if (!$res['options']): ?><div class="alert warn">No courier available.</div><?php endif; ?>
<?php if ($res['rejected']): ?><details><summary class="muted">Unavailable (<?= count($res['rejected']) ?>)</summary><ul class="small"><?php foreach ($res['rejected'] as $x): ?><li><b><?= e($x['label']) ?></b>: <?= e($x['reason']) ?></li><?php endforeach; ?></ul></details><?php endif; ?></div><?php endif; ?>
