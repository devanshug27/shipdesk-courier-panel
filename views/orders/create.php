<?php $edit = $edit ?? null; ?>
<div class="page-h"><div><h1><?= $edit ? 'Order edit: ' . e($edit['order_no']) : 'New Order' ?></h1></div>
<?php if ($edit): ?><a class="btn" href="<?= e(url('/orders/' . $edit['id'])) ?>">← Back</a><?php endif; ?></div>
<form id="order-form" method="post" action="<?= e(url($edit ? '/orders/' . $edit['id'] . '/edit' : '/orders')) ?>"<?= $edit ? ' data-edit="1"' : '' ?>><?= csrf_field() ?>
<div class="card"><h2>Pickup &amp; payment</h2><div class="row">
<div class="f"><label class="l">Pickup location *</label><select name="warehouse_id" required>
<?php foreach ($warehouses as $w): ?><option value="<?= (int) $w['id'] ?>" <?= (string) old('warehouse_id') === (string) $w['id'] ? 'selected' : '' ?>><?= e($w['name']) ?> (<?= e($w['pincode']) ?>)</option><?php endforeach; ?></select>
<?php if (!$warehouses): ?><div class="hint">First add a <a href="<?= e(url('/setup/warehouses')) ?>">Pickup Location</a>.</div><?php endif; ?></div>
<div class="f"><label class="l">Order no<?= $edit ? '' : ' (blank = auto)' ?></label><input type="text" name="order_no" value="<?= e(old('order_no')) ?>"<?= !empty($zoho) ? ' data-zoho-url="' . e(url('/orders/zoho-lookup')) . '" placeholder="Invoice / SO / DC / CN no."' : '' ?>><?php if (!empty($zoho)): ?><div class="hint" id="zoho-status">Enter an invoice, sales order, delivery challan or credit note number to fill details from Zoho Inventory.</div><?php endif; ?></div>
<div class="f"><label class="l">Payment *</label><select name="payment_mode">
<?php foreach (['prepaid' => 'Prepaid', 'cod' => 'COD'] as $k => $l): ?>
<option value="<?= $k ?>" <?= old('payment_mode') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
<label class="chk"><input type="checkbox" name="to_pay" value="1" <?= old('to_pay') ? 'checked' : '' ?>> To-Pay (consignee pays the freight)</label><div class="hint">To-Pay charge is added only for Delhivery B2B and Om Logistics; every courier stays available.</div></div>
<div class="f only-cod"><label class="l">COD amount (₹)</label><input type="number" step="0.01" name="cod_amount" value="<?= e(old('cod_amount')) ?>"<?= $edit ? ' data-touched="1"' : '' ?>></div>
</div></div>
<div class="card"><h2>Consignee</h2><div class="row">
<div class="f"><label class="l">Name *</label><input type="text" name="consignee_name" value="<?= e(old('consignee_name')) ?>" required></div>
<div class="f"><label class="l">Company</label><input type="text" name="consignee_company" value="<?= e(old('consignee_company')) ?>"></div>
<div class="f"><label class="l">GSTIN</label><input type="text" name="gstin" value="<?= e(old('gstin')) ?>" maxlength="15"></div>
<div class="f"><label class="l">Phone (10 digit) *</label><input type="tel" name="phone" value="<?= e(old('phone')) ?>" required></div>
<div class="f"><label class="l">Alternate phone</label><input type="tel" name="alt_phone" value="<?= e(old('alt_phone')) ?>"></div>
<div class="f"><label class="l">Email</label><input type="email" name="email" value="<?= e(old('email')) ?>"></div></div>
<div class="f"><label class="l">Address *</label><textarea name="address" required><?= e(old('address')) ?></textarea></div>
<div class="row"><div class="f"><label class="l">Landmark</label><input type="text" name="landmark" value="<?= e(old('landmark')) ?>"></div>
<div class="f"><label class="l">Pincode *</label><input type="text" name="pincode" data-pin maxlength="6" value="<?= e(old('pincode')) ?>" required></div>
<div class="f"><label class="l">City *</label><input type="text" name="city" value="<?= e(old('city')) ?>" required></div>
<div class="f"><label class="l">State *</label><select name="state" data-state><option value="">Select</option>
<?php foreach ($states as $s): ?><option <?= old('state') === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select></div></div></div>
<div class="card"><div class="card-h"><h2 style="margin:0">Packages (boxes)</h2><button type="button" class="btn sm" data-add="boxes">+ Add another box</button></div>
<div class="hint">One row = identical boxes (use Qty). Boxes with a different size or weight go in a separate row. 1 box → parcel and freight couriers; 2+ boxes → every courier that supports multi-box. Parcel couriers (e.g. Delhivery) charge per box.</div>
<div data-rows="boxes" data-template="#tpl-box"<?= !empty($prefill) ? ' data-prefill="' . e(json_encode($prefill['boxes'])) . '"' : '' ?>></div>
<template id="tpl-box"><div class="box-row" data-row="box">
<div><label class="l">Qty</label><input type="number" min="1" name="boxes[__I__][qty]" value="1"></div>
<div><label class="l">L (cm)</label><input type="number" step="0.1" name="boxes[__I__][length]"></div>
<div><label class="l">B (cm)</label><input type="number" step="0.1" name="boxes[__I__][width]"></div>
<div><label class="l">H (cm)</label><input type="number" step="0.1" name="boxes[__I__][height]"></div>
<div><label class="l">Weight / box (kg)</label><input type="number" step="0.001" name="boxes[__I__][weight]"></div>
<button type="button" class="btn sm danger" data-remove>✕</button></div></template>
<div class="hint" id="wt-summary"></div></div>
<div class="card"><div class="card-h"><h2 style="margin:0">Products</h2><button type="button" class="btn sm" data-add="items">+ Product</button></div>
<div data-rows="items" data-template="#tpl-item"<?= !empty($prefill) ? ' data-prefill="' . e(json_encode($prefill['items'])) . '"' : '' ?>></div>
<template id="tpl-item"><div class="item-row" data-row="item">
<div><label class="l">Name *</label><input type="text" name="items[__I__][name]"></div>
<div><label class="l">SKU</label><input type="text" name="items[__I__][sku]"></div>
<div><label class="l">HSN</label><input type="text" name="items[__I__][hsn]"></div>
<div><label class="l">Qty</label><input type="number" min="1" name="items[__I__][qty]" value="1"></div>
<div><label class="l">Price (₹)</label><input type="number" step="0.01" name="items[__I__][price]"></div>
<button type="button" class="btn sm danger" data-remove>✕</button></div></template>
<div class="row" style="margin-top:10px"><div class="f"><label class="l">Invoice value (₹)</label><input type="number" step="0.01" name="invoice_value" value="<?= e(old('invoice_value')) ?>"<?= $edit ? ' data-touched="1"' : '' ?>></div>
<div class="f"><label class="l">Invoice no</label><input type="text" name="invoice_no" value="<?= e(old('invoice_no')) ?>"></div>
<div class="f"><label class="l">E-way bill no</label><input type="text" name="ewaybill_no" value="<?= e(old('ewaybill_no')) ?>"></div>
<div class="f"><label class="l">Remarks</label><input type="text" name="remarks" value="<?= e(old('remarks')) ?>"></div></div></div>
<button class="btn primary"><?= $edit ? 'Save changes' : 'Save order' ?></button></form>
