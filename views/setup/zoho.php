<?php $has = !empty($cfg['client_id']) || !empty($cfg['refresh_token']); $canEdit = \App\Core\Auth::can('setup', true); ?>
<div class="page-h"><div><h1>Zoho Inventory</h1><p>Type an invoice / sales order / delivery challan / credit note number on a new order and the consignee and products are filled in automatically.</p></div></div>
<div class="alert <?= $connected ? 'success' : 'info' ?>"><?= $connected ? '✔ Connected' : 'Not connected yet' ?></div>
<form class="card" method="post" action="<?= e(url('/setup/integrations/zoho')) ?>"><?= csrf_field() ?>
<h2>Connection <?php if ($has): ?><span class="badge ok" id="cred-badge">🔒 Locked</span><?php endif; ?></h2>
<p class="hint">Stored encrypted (using APP_KEY). Enter these here only — never in chat.</p>
<input type="hidden" name="creds_unlocked" id="creds_unlocked" value="<?= $has ? '0' : '1' ?>">
<?php if ($has && $canEdit): ?><p><button type="button" class="btn sm" id="cred-unlock" data-confirm-msg="Change the Zoho connection details?">🔓 Unlock to edit</button></p><?php endif; ?>
<div class="row">
<div class="f"><label class="l">Data centre</label><select name="dc" <?= $has ? 'disabled' : '' ?> data-cred><?php foreach ($dcs as $d): ?><option value="<?= e($d) ?>" <?= ($cfg['dc'] ?? 'in') === $d ? 'selected' : '' ?>><?= e($d === 'in' ? 'India (.in)' : '.' . $d) ?></option><?php endforeach; ?></select></div>
<div class="f"><label class="l">Client ID</label><input type="text" name="client_id" value="<?= e($cfg['client_id'] ?? '') ?>" autocomplete="off" <?= $has ? 'disabled' : '' ?> data-cred></div>
<div class="f"><label class="l">Client Secret</label><input type="password" name="client_secret" placeholder="<?= !empty($cfg['client_secret']) ? '•••••• (saved)' : '' ?>" autocomplete="off" <?= $has ? 'disabled' : '' ?> data-cred></div>
<div class="f"><label class="l">Grant code (one-time)</label><input type="password" name="grant_code" placeholder="<?= !empty($cfg['refresh_token']) ? '•••••• (refresh token saved)' : '' ?>" autocomplete="off" <?= $has ? 'disabled' : '' ?> data-cred><div class="hint">From the Zoho API Console (Self Client). Valid ~10 minutes; used once to get a permanent refresh token.</div></div>
<div class="f"><label class="l">Organization ID</label><input type="text" name="organization_id" value="<?= e($cfg['organization_id'] ?? '') ?>" autocomplete="off" <?= $has ? 'disabled' : '' ?> data-cred><div class="hint">Leave blank to detect it automatically.</div></div>
</div>
<?php if ($canEdit): ?><button class="btn primary">Save</button><?php endif; ?>
</form>
<?php if ($connected && $canEdit): ?><form method="post" action="<?= e(url('/setup/integrations/zoho/test')) ?>"><?= csrf_field() ?><button class="btn">Test connection</button></form><?php endif; ?>
<div class="card" style="margin-top:18px"><h2>One-time setup in Zoho</h2>
<ol class="small">
<li>Open the Zoho API Console (api-console.zoho.in for India) &rarr; <b>Add Client</b> &rarr; <b>Self Client</b>. Copy the Client ID and Client Secret.</li>
<li>In the Self Client's <b>Generate Code</b> tab, use these scopes: <span class="mono">ZohoInventory.invoices.READ,ZohoInventory.salesorders.READ,ZohoInventory.deliverychallans.READ,ZohoInventory.creditnotes.READ,ZohoInventory.contacts.READ,ZohoInventory.settings.READ</span>. Set a 10 minute duration and click Create.</li>
<li>Paste the Client ID, Client Secret and the generated code above and Save. The panel exchanges the code for a permanent refresh token and finds your organization.</li>
</ol></div>
