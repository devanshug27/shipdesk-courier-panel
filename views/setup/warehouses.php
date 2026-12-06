<div class="page-h"><div><h1>Pickup Locations</h1></div></div>
<div class="card flush"><div class="table-wrap"><table class="tbl"><thead><tr><th>Name</th><th>Contact</th><th>Address</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $w): ?><tr><td><b><?= e($w['name']) ?></b> <?= $w['is_default'] ? '<span class="badge ok">Default</span>' : '' ?></td><td><?= e($w['contact_name']) ?><div class="small muted"><?= e($w['phone']) ?></div></td>
<td><?= e($w['address']) ?>, <?= e($w['city']) ?>, <?= e($w['state']) ?> - <?= e($w['pincode']) ?></td><td><?= $w['active'] ? badge('accepted') : badge('cancelled') ?></td>
<td class="nowrap"><a class="btn sm" href="<?= e(url('/setup/warehouses?edit=' . $w['id'])) ?>">Edit</a>
<?php if (\App\Core\Auth::can('setup', true) && !$w['is_default']): ?><form style="display:inline" method="post" action="<?= e(url('/setup/warehouses/' . $w['id'] . '/default')) ?>"><?= csrf_field() ?><button class="btn sm">Make default</button></form>
<form style="display:inline" method="post" action="<?= e(url('/setup/warehouses/' . $w['id'] . '/toggle')) ?>"><?= csrf_field() ?><button class="btn sm"><?= $w['active'] ? 'Off' : 'On' ?></button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php if (\App\Core\Auth::can('setup', true)): $e = $edit ?: []; $v = static fn($k) => e((string) ($e[$k] ?? '')); ?>
<form class="card" method="post" action="<?= e(url('/setup/warehouses')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) ($e['id'] ?? 0) ?>"><h2><?= $edit ? 'Edit: ' . e($edit['name']) : 'New pickup location' ?></h2><div class="row">
<div class="f"><label class="l">Name *</label><input type="text" name="name" value="<?= $v('name') ?>" required></div><div class="f"><label class="l">Contact person *</label><input type="text" name="contact_name" value="<?= $v('contact_name') ?>" required></div>
<div class="f"><label class="l">Phone *</label><input type="tel" name="phone" value="<?= $v('phone') ?>" required></div><div class="f"><label class="l">Email</label><input type="email" name="email" value="<?= $v('email') ?>"></div></div>
<div class="f"><label class="l">Address *</label><textarea name="address" required><?= $v('address') ?></textarea></div><div class="row">
<div class="f"><label class="l">City *</label><input type="text" name="city" value="<?= $v('city') ?>" required></div>
<div class="f"><label class="l">State *</label><select name="state" required><option value="">Select</option><?php foreach ($states as $s): ?><option <?= ($e['state'] ?? '') === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select></div>
<div class="f"><label class="l">Pincode *</label><input type="text" name="pincode" maxlength="6" value="<?= $v('pincode') ?>" required></div><div class="f"><label class="l">GSTIN</label><input type="text" name="gstin" value="<?= $v('gstin') ?>"></div>
<div class="f"><label class="l">Name registered with the courier (alias)</label><input type="text" name="courier_alias" value="<?= $v('courier_alias') ?>"></div></div>
<button class="btn primary">Save</button> <?php if ($edit): ?><a class="btn" href="<?= e(url('/setup/warehouses')) ?>">Cancel</a><?php endif; ?></form><?php endif; ?>
