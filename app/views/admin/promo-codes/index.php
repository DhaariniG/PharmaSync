<?php require __DIR__ . '/../partials/layout_top.php'; ?>
<div class="page-head"><div><h1>Promo Code Management</h1><p>Create and manage online order discounts, validity periods and usage limits.</p></div></div>
<div class="stat-grid cols-3">
    <div class="stat-card"><div class="stat-label">Total promotions (not deleted)</div><div class="stat-value"><?= count(array_filter($promos, fn($p) => $p['deleted_at'] === null)) ?></div></div>
    <div class="stat-card"><div class="stat-label">Available now</div><div class="stat-value"><?= count(array_filter($promos, fn($p) => PromoCode::state($p) === 'Available')) ?></div></div>
    <div class="stat-card"><div class="stat-label">Total orders using codes</div><div class="stat-value"><?= (int) array_sum(array_column($promos, 'used_count')) ?></div></div>
</div>
<?php $editing = false; $values = []; require __DIR__ . '/form.php'; ?>
<div class="panel promo-list">
    <div class="form-panel"><h2>All promo codes</h2><p>Deleted promotions remain visible for historical reporting and cannot be reused.</p></div>
    <div class="ui-table-wrap"><table class="data-table"><thead><tr><th>Code</th><th>Discount</th><th>Validity</th><th>Uses / limit</th><th>Status</th><th>Actions</th></tr></thead><tbody>
    <?php if (!$promos): ?><tr><td colspan="6" class="empty-row">No promo codes yet.</td></tr><?php endif; ?>
    <?php foreach ($promos as $promo): $state = PromoCode::state($promo); ?>
        <tr><td><strong><?= e($promo['code']) ?></strong></td><td><?= e($promo['discount_pct']) ?>%</td><td><?= e($promo['starts_on'] ?? 'Any time') ?><br>to <?= e($promo['expires_on'] ?? 'No expiry') ?></td>
        <td><?= (int) $promo['used_count'] ?> / <?= e($promo['usage_limit'] ?? 'Unlimited') ?></td><td><span class="badge <?= $state === 'Available' ? 'badge-green' : 'badge-gray' ?>"><?= e($state) ?></span></td>
        <td><div class="promo-actions"><a class="btn btn-outline btn-sm" href="<?= e(url('/admin/promo-codes/detail?code=' . rawurlencode($promo['code']))) ?>"><?= $promo['deleted_at'] === null ? 'Edit / history' : 'History' ?></a>
        <?php if ($promo['deleted_at'] === null): ?>
        <form method="post" action="<?= e(url('/admin/promo-codes/toggle')) ?>"><?= csrf_field() ?><input type="hidden" name="code" value="<?= e($promo['code']) ?>"><input type="hidden" name="active" value="<?= (int) $promo['active'] ? '0' : '1' ?>"><button class="btn btn-outline btn-sm" type="submit"><?= (int) $promo['active'] ? 'Deactivate' : 'Activate' ?></button></form>
        <form method="post" action="<?= e(url('/admin/promo-codes/delete')) ?>" onsubmit="return confirm('Delete this promotion? Its code will be permanently retired, but order history will be preserved.');"><?= csrf_field() ?><input type="hidden" name="code" value="<?= e($promo['code']) ?>"><button class="btn btn-danger btn-sm" type="submit">Delete</button></form>
        <?php endif; ?></div></td></tr>
    <?php endforeach; ?></tbody></table></div>
</div>
<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
