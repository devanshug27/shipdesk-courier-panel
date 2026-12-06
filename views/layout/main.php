<?php
use App\Core\Auth;
use App\Services\Settings;
use App\Services\SlaService;
use App\Services\Wallet;
$path = '/' . trim(\App\Core\Request::capture()->path, '/');
$on = static fn(string $p) => ($p === '/' ? $path === '/'
    : ($p === '/orders' ? ($path === '/orders' || (str_starts_with($path, '/orders/') && $path !== '/orders/create'))
    : str_starts_with($path, $p))) ? ' on' : '';
$u = Auth::user();
$bal = Wallet::balance();
$low = $bal < Settings::num('low_balance_alert');
$ndrOpen = (int) \App\Core\DB::val("SELECT COUNT(1) FROM ndr_cases WHERE status='open'");
$link = static function (string $href, string $label, string $mod = '', string $pill = '') use ($on) {
    if ($mod !== '' && !Auth::can($mod)) return '';
    return '<a class="nav' . $on($href) . '" href="' . e(url($href)) . '"><span>' . e($label) . '</span>' . ($pill !== '' && $pill !== '0' ? '<b class="pill">' . e($pill) . '</b>' : '') . '</a>';
};
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title ?? 'ShipDesk') ?> · ShipDesk</title>
<link rel="stylesheet" href="<?= e(asset('app.css')) ?>"></head><body>
<aside class="sidebar">
  <div class="brand"><i>🚚</i> ShipDesk</div>
  <?= $link('/', 'Dashboard') ?>
  <div class="nav-h">Shipping</div>
  <?= $link('/orders/create', 'New Order', 'orders') ?>
  <?= $link('/orders', 'Orders', 'orders') ?>
  <?= $link('/shipments', 'Shipments', 'shipments') ?>
  <?= $link('/tools/rates', 'Rate Calculator', 'tools') ?>
  <div class="nav-h">Post-ship</div>
  <?= $link('/ndr', 'NDR / RTO', 'ndr', (string) $ndrOpen) ?>
  <?= $link('/sla', 'SLA Breaches', 'ndr') ?>
  <div class="nav-h">Finance</div>
  <?= $link('/finance/wallet', 'Wallet', 'finance') ?>
  <?= $link('/finance/cod', 'COD Remittance', 'finance') ?>
  <?= $link('/finance/weight', 'Weight Disputes', 'finance') ?>
  <?= $link('/finance/audit', 'Freight Audit', 'finance') ?>
  <div class="nav-h">Setup</div>
  <?= $link('/setup/couriers', 'Couriers', 'setup') ?>
  <?= $link('/setup/ratecards', 'Rate Cards', 'setup') ?>
  <?= $link('/setup/rules', 'Courier Rules', 'setup') ?>
  <?= $link('/setup/serviceability', 'Serviceability', 'setup') ?>
  <?= $link('/setup/warehouses', 'Pickup Locations', 'setup') ?>
  <?= $link('/setup/integrations/zoho', 'Zoho Inventory', 'setup') ?>
  <div class="nav-h">More</div>
  <?= $link('/reports', 'Reports', 'reports') ?>
  <?php if (Auth::can('users')): ?>
    <?= $link('/settings', 'Settings') ?>
    <?= $link('/settings/users', 'Users') ?>
    <?= $link('/settings/activity', 'Activity Log') ?>
  <?php endif; ?>
</aside>
<div class="main">
  <div class="top">
    <button class="menu-btn" type="button">☰</button><div class="grow"></div>
    <?php if (Auth::can('finance')): ?><a class="wallet-chip<?= $low ? ' low' : '' ?>" href="<?= e(url('/finance/wallet')) ?>"><?= e(money($bal)) ?></a><?php endif; ?>
    <span class="user"><?= e($u['name'] ?? '') ?> · <?= e(Auth::roles()[$u['role'] ?? ''] ?? '') ?></span>
    <a class="small" href="<?= e(url('/account/password')) ?>">Password</a>
    <form method="post" action="<?= e(url('/logout')) ?>"><?= csrf_field() ?><button class="btn sm">Logout</button></form>
  </div>
  <div class="content">
    <?php foreach (flashes() as $f): ?><div class="alert <?= e($f['type']) ?>"><?= e($f['msg']) ?></div><?php endforeach; ?>
    <?= $content ?>
  </div>
</div>
<script src="<?= e(asset('app.js')) ?>"></script>
</body></html>
