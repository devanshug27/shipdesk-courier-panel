<div class="page-h"><div><h1>Courier Rules</h1><p>Which courier to prefer / exclude / force during auto-assign. A lower priority number is applied first.</p></div></div>
<div class="card flush"><div class="table-wrap"><table class="tbl"><thead><tr><th>Priority</th><th>Name</th><th>Conditions</th><th>Action</th><th></th></tr></thead><tbody>
<?php foreach ($rules as $r): $c = [];
 if ($r['cond_payment']) $c[] = 'Payment=' . strtoupper($r['cond_payment']); if ($r['cond_type']) $c[] = $r['cond_type'] === 'b2b' ? 'Multi box' : 'Single box';
 if ($r['cond_zone']) $c[] = 'Zone ' . $r['cond_zone']; if ($r['cond_state']) $c[] = $r['cond_state'];
 if ($r['cond_weight_min'] !== null) $c[] = 'Wt ≥ ' . (float) $r['cond_weight_min']; if ($r['cond_weight_max'] !== null) $c[] = 'Wt ≤ ' . (float) $r['cond_weight_max'];
 if ($r['cond_value_min'] !== null) $c[] = 'Value ≥ ' . (float) $r['cond_value_min']; if ($r['cond_value_max'] !== null) $c[] = 'Value ≤ ' . (float) $r['cond_value_max']; ?>
<tr><td><?= (int) $r['priority'] ?></td><td><?= e($r['name']) ?> <?= $r['enabled'] ? '' : '<span class="badge muted">off</span>' ?></td><td><?= e($c ? implode(' · ', $c) : 'Always') ?></td>
<td><b><?= e(strtoupper($r['action'])) ?></b> → <?= e($labels[$r['courier_code']] ?? $r['courier_code']) ?></td>
<td class="nowrap"><?php if (\App\Core\Auth::can('setup', true)): ?><form style="display:inline" method="post" action="<?= e(url('/setup/rules/' . $r['id'] . '/toggle')) ?>"><?= csrf_field() ?><button class="btn sm"><?= $r['enabled'] ? 'Off' : 'On' ?></button></form>
<form style="display:inline" method="post" action="<?= e(url('/setup/rules/' . $r['id'] . '/delete')) ?>" data-confirm="Delete this rule?"><?= csrf_field() ?><button class="btn sm danger">Delete</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$rules): ?><tr><td colspan="5" class="empty">No rules yet. Add one below.</td></tr><?php endif; ?></tbody></table></div></div>
<?php if (\App\Core\Auth::can('setup', true)): ?><form class="card" method="post" action="<?= e(url('/setup/rules')) ?>"><?= csrf_field() ?><h2>New rule</h2><div class="row">
<div class="f"><label class="l">Name</label><input type="text" name="name" placeholder="e.g. Heavy COD → Xpressbees"></div><div class="f"><label class="l">Priority</label><input type="number" name="priority" value="10"></div>
<div class="f"><label class="l">Action</label><select name="action"><option value="prefer">Prefer (show first)</option><option value="exclude">Exclude (remove)</option><option value="force">Force (only this one)</option></select></div>
<div class="f"><label class="l">Courier</label><select name="courier_code"><?php foreach ($accounts as $a): ?><option value="<?= e($a['code']) ?>"><?= e($a['label']) ?></option><?php endforeach; ?></select></div></div>
<h3>Conditions (blank = any)</h3><div class="row">
<div class="f"><label class="l">Payment</label><select name="cond_payment"><option value="">Any</option><option value="prepaid">Prepaid</option><option value="cod">COD</option><option value="topay">To-Pay (flag)</option></select></div>
<div class="f"><label class="l">Boxes</label><select name="cond_type"><option value="">Any</option><option value="b2c">Single box</option><option value="b2b">Multi box (2+)</option></select></div>
<div class="f"><label class="l">Zone</label><select name="cond_zone"><option value="">Any</option><?php foreach ($zones as $z => $n): ?><option value="<?= $z ?>"><?= $z ?> - <?= e($n) ?></option><?php endforeach; ?></select></div>
<div class="f"><label class="l">Destination state</label><select name="cond_state"><option value="">Any</option><?php foreach ($states as $s): ?><option><?= e($s) ?></option><?php endforeach; ?></select></div></div>
<div class="row"><div class="f"><label class="l">Weight min (kg)</label><input type="number" step="0.01" name="cond_weight_min"></div><div class="f"><label class="l">Weight max (kg)</label><input type="number" step="0.01" name="cond_weight_max"></div>
<div class="f"><label class="l">Value min (₹)</label><input type="number" step="0.01" name="cond_value_min"></div><div class="f"><label class="l">Value max (₹)</label><input type="number" step="0.01" name="cond_value_max"></div></div>
<button class="btn primary">Add rule</button></form><?php endif; ?>
