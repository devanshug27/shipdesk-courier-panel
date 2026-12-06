<div class="page-h"><div><h1>Change password</h1></div></div>
<form class="card" method="post" action="<?= e(url('/account/password')) ?>" style="max-width:420px"><?= csrf_field() ?>
<div class="f"><label class="l">Current password</label><input type="password" name="current_password" required></div>
<div class="f"><label class="l">New password (at least 10 characters)</label><input type="password" name="new_password" required minlength="10"></div>
<div class="f"><label class="l">Confirm new password</label><input type="password" name="confirm_password" required minlength="10"></div>
<button class="btn primary">Save</button></form>
