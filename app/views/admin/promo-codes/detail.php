<?php require __DIR__ . '/../partials/layout_top.php'; ?>
<a class="back-link" href="<?= e(url('/admin/promo-codes')) ?>"><i data-lucide="arrow-left"></i> Promo Codes</a>
<div class="page-head"><div><h1><?= e($promo['code']) ?></h1><p>Current status: <?= e(PromoCode::state($promo)) ?> · <?= e($promo['discount_pct']) ?>% discount</p></div></div>
<div class="stat-grid cols-3">
    <div class="stat-card"><div class="stat-label">Orders using this code</div><div class="stat-value"><?= (int) $summary['order_count'] ?></div></div>
    <div class="stat-card"><div class="stat-label">Remaining uses</div><div class="stat-value"><?= $promo['usage_limit'] === null ? 'Unlimited' : max(0, (int) $promo['usage_limit'] - (int) $promo['used_count']) ?></div></div>
    <div class="stat-card"><div class="stat-label">Total recorded order discounts</div><div class="stat-value"><?= e(money($summary['discount_total'])) ?></div></div>
</div>
<?php if ($promo['deleted_at'] === null): $editing = true; $values = $promo; require __DIR__ . '/form.php'; else: ?>
<div class="panel form-panel">This promotion was deleted on <?= e(dt($promo['deleted_at'])) ?>. It cannot be edited or reactivated.</div>
<?php endif; ?>
<div class="panel promo-list">
    <div class="form-panel"><h2>Usage history</h2><p>One use per placed order, including cancelled or rejected orders. Amounts reflect the current saved order totals after any pharmacist adjustments, not necessarily collected revenue.</p></div>
    <div class="ui-table-wrap"><table class="data-table"><thead><tr><th>Order</th><th>Customer</th><th>Placed</th><th>Order status</th><th>Discount rate</th><th>Discount</th><th>Order total</th></tr></thead><tbody>
    <?php if (!$history): ?><tr><td colspan="7" class="empty-row">No orders have used this code.</td></tr><?php endif; ?>
    <?php foreach ($history as $order): ?>
    <tr><td><a href="<?= e(url('/admin/orders/detail?id=' . (int) $order['order_id'])) ?>"><?= e($order['order_reference']) ?></a></td><td><?= e($order['customer_name']) ?></td><td><?= e(dt($order['created_at'])) ?></td><td><?= e(str_replace('_', ' ', $order['status'])) ?></td><td><?= e($order['discount_pct']) ?>%</td><td><?= e(money($order['discount'])) ?></td><td><?= e(money($order['total_amount'])) ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
    <?php $shown = count($history); $label = 'orders'; $baseUrl = url('/admin/promo-codes/detail'); $filters = ['code' => $promo['code']]; require __DIR__ . '/../partials/pagination.php'; ?>
</div>
<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
