<div class="page-h"><div><h1>Couriers</h1><p>Each courier's account, mode, priority and charges</p></div></div>
<div class="alert info">In <b>MOCK</b> mode a courier runs simulated booking/tracking (nothing is sent to the real courier). Choose <b>LIVE</b> only once that courier's API is connected in the code.</div>
<form method="post" action="<?= e(url('/setup/couriers/priorities')) ?>"><?= csrf_field() ?>
<div class="card flush"><div class="table-wrap"><table class="tbl"><thead><tr><th>Courier</th><th>Type</th><th>Mode</th><th>Enabled</th><th>Credentials</th><th>Rate zones</th><th>Pincodes</th><th>Max wt</th><th>Priority</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $c): ?><tr><td><b><?= e($c['label']) ?></b><div class="small muted mono"><?= e($c['code']) ?></div></td><td><?= e(strtoupper($c['kind'])) ?></td>
<td><?= $c['mode'] === 'live' ? '<span class="live-tag">LIVE</span>' : '<span class="mock-tag">MOCK</span>' ?></td><td><?= $c['enabled'] ? badge('accepted') : badge('cancelled') ?></td>
<td><?= (int) $c['creds_set'] ?> fields set</td><td><?= (int) $c['rate_zones'] ?>/5</td><td><?= (int) $c['pincodes'] ?: 'all' ?></td>
<td><?= (float) $c['max_weight'] > 0 ? e((string) (float) $c['max_weight']) . ' kg' : '—' ?></td>
<td><input type="number" min="1" name="priority[<?= e($c['code']) ?>]" value="<?= (int) $c['priority'] ?>" style="width:70px"></td>
<td><a class="btn sm" href="<?= e(url('/setup/couriers/' . $c['code'])) ?>">Edit</a></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php if (\App\Core\Auth::can('setup', true)): ?><button class="btn">Save priorities</button><?php endif; ?></form>
