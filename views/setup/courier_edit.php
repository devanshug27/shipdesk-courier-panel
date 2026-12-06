<div class="page-h"><div><h1><?= e($acc['label']) ?></h1><p class="mono"><?= e($acc['code']) ?></p></div><a class="btn" href="<?= e(url('/setup/couriers')) ?>">← Back</a></div>
<form method="post" action="<?= e(url('/setup/couriers/' . $acc['code'])) ?>"><?= csrf_field() ?>
<div class="card"><h2>Account</h2><div class="row">
<div class="f"><label class="l">Mode</label><select name="mode"><option value="mock" <?= $acc['mode'] === 'mock' ? 'selected' : '' ?>>MOCK (test / simulated)</option><option value="live" <?= $acc['mode'] === 'live' ? 'selected' : '' ?>>LIVE (real courier)</option></select></div>
<div class="f"><label class="l">Priority (lower = first)</label><input type="number" min="1" name="priority" value="<?= (int) $acc['priority'] ?>"></div>
<div class="f"><label class="l">Max weight (kg, 0 = no limit)</label><input type="number" step="0.01" name="max_weight" value="<?= e((string) (float) $acc['max_weight']) ?>"></div></div>
<label class="check"><input type="checkbox" name="enabled" value="1" <?= $acc['enabled'] ? 'checked' : '' ?>> Enabled</label></div>
<?php $hasCreds = count(array_filter($creds, static fn($v) => trim((string) $v) !== '')) > 0; ?>
<div class="card" id="cred-card"><h2>Credentials <?php if ($hasCreds): ?><span class="badge ok" id="cred-badge">🔒 Locked</span><?php endif; ?></h2>
<p class="hint">Stored encrypted (using APP_KEY). Leaving a secret field blank keeps the saved value. Never share these in chat — enter them here only.</p>
<input type="hidden" name="creds_unlocked" id="creds_unlocked" value="<?= $hasCreds ? '0' : '1' ?>">
<?php if ($hasCreds && \App\Core\Auth::can('setup', true)): ?><p><button type="button" class="btn sm" id="cred-unlock" data-confirm-msg="Change credentials? A wrong token will make live bookings fail.">🔓 Unlock to edit</button></p><?php endif; ?>
<div class="row">
<?php foreach ($fields as $key => $m): ?><div class="f"><label class="l"><?= e($m['label']) ?></label>
<input type="<?= $m['secret'] ? 'password' : 'text' ?>" name="cred_<?= e($key) ?>" value="<?= $m['secret'] ? '' : e($creds[$key] ?? '') ?>" placeholder="<?= $m['secret'] && !empty($creds[$key]) ? '•••••• (saved)' : '' ?>" autocomplete="off" <?= $hasCreds ? 'disabled data-cred' : 'data-cred' ?>>
<?php if (!empty($m['hint'])): ?><div class="hint"><?= e($m['hint']) ?></div><?php endif; ?></div><?php endforeach; ?></div></div>
<div class="card"><h2>Charges &amp; settings</h2><?php if (!empty($apiManaged)): ?><p class="hint">COD, fuel, ODA, FOV and handling charges come from this courier's API (they are included in the total), so they are not shown here.</p><?php endif; ?><div class="row">
<?php $lbl = ['vol_divisor' => 'Volumetric divisor (cm³/kg)', 'cod_fixed' => 'COD fixed (₹)', 'cod_pct' => 'COD % of amount', 'fuel_pct' => 'Fuel surcharge %', 'fov_pct' => 'FOV / owner risk % (on invoice)', 'handling' => 'Handling / LR fee (₹)', 'oda_fee' => 'ODA surcharge (₹)', 'tat_days' => 'TAT (days) - backup only, used when the API gives none', 'pickup_request' => 'Send a pickup request with each booking (1 = yes, 0 = no)']; ?>
<?php foreach ($cfg as $k => $v): ?><div class="f"><label class="l"><?= e($lbl[$k] ?? $k) ?></label><input type="number" step="0.01" name="cfg_<?= e($k) ?>" value="<?= e((string) $v) ?>"></div><?php endforeach; ?></div></div>
<?php if (\App\Core\Auth::can('setup', true)): ?><button class="btn primary">Save</button><?php endif; ?></form>
