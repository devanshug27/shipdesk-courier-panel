<div class="page-h"><div><h1>Users</h1><p>Team members and their roles</p></div></div>
<div class="card flush"><div class="table-wrap"><table class="tbl"><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Last login</th><th>Update</th></tr></thead><tbody>
<?php foreach ($rows as $u): ?><tr><td><?= e($u['name']) ?></td><td><?= e($u['email']) ?></td><td><?= e($roles[$u['role']] ?? $u['role']) ?></td><td><?= $u['active'] ? badge('accepted') : badge('cancelled') ?></td><td><?= e(fmt_dt($u['last_login_at'] ?? null)) ?></td>
<td><form class="row tight" method="post" action="<?= e(url('/settings/users/' . $u['id'])) ?>"><?= csrf_field() ?>
<?php if ((int) $u['id'] !== (int) $me): ?><select name="role" style="width:130px"><?php foreach ($roles as $k => $l): ?><option value="<?= $k ?>" <?= $u['role'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><?php endif; ?>
<input type="password" name="password" placeholder="New password" style="width:130px" autocomplete="new-password"><button class="btn sm">Save</button>
<?php if ((int) $u['id'] !== (int) $me): ?><button class="btn sm" name="toggle" value="1"><?= $u['active'] ? 'Disable' : 'Enable' ?></button><?php endif; ?></form></td></tr><?php endforeach; ?></tbody></table></div></div>
<form class="card" method="post" action="<?= e(url('/settings/users')) ?>"><?= csrf_field() ?><h2>New user</h2><div class="row">
<div class="f"><label class="l">Name</label><input type="text" name="name" required></div><div class="f"><label class="l">Email</label><input type="email" name="email" required></div>
<div class="f"><label class="l">Password (10+ char)</label><input type="password" name="password" required minlength="10" autocomplete="new-password"></div>
<div class="f"><label class="l">Role</label><select name="role"><?php foreach ($roles as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select></div></div><button class="btn primary">Create user</button></form>
