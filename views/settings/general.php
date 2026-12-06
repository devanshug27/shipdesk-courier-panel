<div class="page-h"><div><h1>Settings</h1></div></div>
<form class="card" method="post" action="<?= e(url('/settings')) ?>" style="max-width:760px"><?= csrf_field() ?>
<div class="f"><label class="l">Company name</label><input type="text" name="company_name" value="<?= e($s['company_name']) ?>"></div>
<div class="row"><div class="f"><label class="l">GST %</label><input type="number" step="0.01" name="gst_pct" value="<?= e($s['gst_pct']) ?>"></div>
<div class="f"><label class="l">Auto-assign mode</label><select name="auto_assign_mode"><option value="cheapest" <?= $s['auto_assign_mode'] === 'cheapest' ? 'selected' : '' ?>>Cheapest</option><option value="priority" <?= $s['auto_assign_mode'] === 'priority' ? 'selected' : '' ?>>Courier priority</option></select></div></div>
<label class="check"><input type="checkbox" name="rates_include_gst" value="1" <?= $s['rates_include_gst'] === '1' ? 'checked' : '' ?>> Rate cards already include GST</label>
<h2 style="margin-top:18px">COD &amp; wallet</h2><div class="row"><div class="f"><label class="l">COD remittance (days after delivery)</label><input type="number" name="cod_remit_days" value="<?= e($s['cod_remit_days']) ?>"></div>
<div class="f"><label class="l">Low wallet alert (₹)</label><input type="number" name="low_balance_alert" value="<?= e($s['low_balance_alert']) ?>"></div>
<div class="f"><label class="l">E-way bill required (invoice above ₹)</label><input type="number" name="ewaybill_threshold" value="<?= e($s['ewaybill_threshold']) ?>"></div></div>
<h2>SLA thresholds</h2><div class="row"><div class="f"><label class="l">Pickup overdue (hours)</label><input type="number" name="sla_pickup_hours" value="<?= e($s['sla_pickup_hours']) ?>"></div>
<div class="f"><label class="l">Transit stuck (hours)</label><input type="number" name="sla_transit_hours" value="<?= e($s['sla_transit_hours']) ?>"></div>
<div class="f"><label class="l">NDR unactioned (hours)</label><input type="number" name="sla_ndr_hours" value="<?= e($s['sla_ndr_hours']) ?>"></div>
<div class="f"><label class="l">RTO stuck (days)</label><input type="number" name="sla_rto_days" value="<?= e($s['sla_rto_days']) ?>"></div></div>
<button class="btn primary">Save</button></form>
