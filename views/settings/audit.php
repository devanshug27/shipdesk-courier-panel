<div class="page-h"><div><h1>Activity Log</h1><p>Last 300 actions</p></div></div>
<div class="card flush"><div class="table-wrap"><table class="tbl"><thead><tr><th>Time</th><th>User</th><th>Action</th><th>Detail</th></tr></thead><tbody>
<?php foreach ($rows as $a): ?><tr><td class="nowrap"><?= e(fmt_dt($a['created_at'])) ?></td><td><?= e($a['name'] ?? '—') ?></td><td class="mono"><?= e($a['action']) ?></td><td><?= e($a['detail']) ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="4" class="empty">Nothing yet.</td></tr><?php endif; ?></tbody></table></div></div>
