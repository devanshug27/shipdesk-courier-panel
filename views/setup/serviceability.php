<div class="page-h"><div><h1>Serviceability &amp; Pincodes</h1></div></div>
<div class="alert info">If no serviceability CSV is imported for a courier, <b>all pincodes are treated as serviceable</b> for it. Importing the pincode directory (<?= (int) $pincodes ?> loaded) makes zone calculation exact; otherwise zones are estimated from the pincode prefix.</div>
<?php if (\App\Core\Auth::can('setup', true)): ?><div class="grid g2">
<form class="card" method="post" enctype="multipart/form-data" action="<?= e(url('/setup/serviceability/import')) ?>"><?= csrf_field() ?><h2>Courier serviceability CSV</h2>
<div class="f"><label class="l">Courier</label><select name="courier"><?php foreach ($accounts as $a): ?><option value="<?= e($a['code']) ?>"><?= e($a['label']) ?> (<?= (int) ($stats[$a['code']] ?? 0) ?> pincodes)</option><?php endforeach; ?></select></div>
<div class="f"><input type="file" name="csv" accept=".csv" required><div class="hint">Columns: pincode, cod, prepaid, oda (1/0). Header row required.</div></div>
<label class="check"><input type="checkbox" name="replace" value="1"> Replace the existing list</label><br><button class="btn primary">Import</button></form>
<form class="card" method="post" enctype="multipart/form-data" action="<?= e(url('/setup/pincodes/import')) ?>"><?= csrf_field() ?><h2>Pincode directory (city/state)</h2>
<div class="f"><input type="file" name="csv" accept=".csv" required><div class="hint">Columns: pincode, city (or district), state.</div></div><button class="btn primary">Import</button></form></div>
<form class="card" method="post" action="<?= e(url('/setup/blocks')) ?>"><?= csrf_field() ?><h2>Block a pincode</h2><div class="row">
<div class="f"><label class="l">Pincode</label><input type="text" name="pincode" maxlength="6" required></div>
<div class="f"><label class="l">Courier</label><select name="courier_code"><option value="">All couriers</option><?php foreach ($accounts as $a): ?><option value="<?= e($a['code']) ?>"><?= e($a['label']) ?></option><?php endforeach; ?></select></div>
<div class="f"><label class="l">Reason</label><input type="text" name="reason"></div></div><button class="btn primary">Block</button></form><?php endif; ?>
<div class="card flush"><div class="card-h"><h2 style="margin:0">Blocked pincodes</h2></div><table class="tbl"><tbody>
<?php foreach ($blocks as $b): ?><tr><td class="mono"><?= e($b['pincode']) ?></td><td><?= $b['courier_code'] ? e($labels[$b['courier_code']] ?? $b['courier_code']) : 'All couriers' ?></td><td><?= e($b['reason']) ?></td>
<td class="right"><?php if (\App\Core\Auth::can('setup', true)): ?><form method="post" action="<?= e(url('/setup/blocks/' . $b['id'] . '/remove')) ?>"><?= csrf_field() ?><button class="btn sm">Remove</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$blocks): ?><tr><td class="empty">No blocked pincodes.</td></tr><?php endif; ?></tbody></table></div>
