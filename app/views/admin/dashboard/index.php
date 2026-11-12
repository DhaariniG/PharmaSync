<?php
/**
 * Admin dashboard. Every number is live from the database (see
 * AdminDashboardController) and every card links to the screen it comes from.
 * Variables: $users_by_role, $sales_today, $sales_month, $order_counts,
 * $po_pending, $open_deliveries, $failed_deliveries, $low_stock,
 * $open_complaints, $recent_orders, $recent_logs.
 */
require __DIR__ . '/../partials/badges.php';

$roleNames = [
    Status::ROLE_CUSTOMER          => 'Customers',
    Status::ROLE_PHARMACIST        => 'Pharmacists',
    Status::ROLE_INVENTORY_MANAGER => 'Inventory Managers',
    Status::ROLE_DELIVERY_PARTNER  => 'Delivery Partners',
    Status::ROLE_ADMIN             => 'Admins',
];

// [label, value, link, extra css class]
$attentionCards = [
    ['Pending PO approvals', (int) $po_pending, '/admin/purchase-orders', $po_pending > 0 ? 'accent-amber' : ''],
    ['Open deliveries', (int) $open_deliveries, '/admin/deliveries', ''],
    ['Failed deliveries', (int) $failed_deliveries, '/admin/deliveries?status=' . Status::DELIVERY_FAILED, $failed_deliveries > 0 ? 'accent-red' : ''],
    ['Low-stock medicines', (int) $low_stock, '/admin/inventory?stock=low', $low_stock > 0 ? 'accent-red' : ''],
    ['Unresolved complaints', (int) $open_complaints,
        '/admin/feedback?type=' . Status::FEEDBACK_TYPE_COMPLAINT . '&status=' . Status::FEEDBACK_PENDING, $open_complaints > 0 ? 'accent-amber' : ''],
];
require __DIR__ . '/../partials/layout_top.php';
?>

<div class="page-head">
    <div>
        <h1>Dashboard</h1>
        <p>Live numbers for <?= e(date('l, d M Y')) ?>. Click a card to open its screen.</p>
    </div>
</div>

<!-- Sales: sum of Successful payments (online and counter) -->
<div class="stat-grid cols-4">
    <a class="stat-card" href="<?= url('/admin/reports/sales?date_from=' . date('Y-m-d') . '&date_to=' . date('Y-m-d')) ?>">
        <div class="stat-label">Sales today</div>
        <div class="stat-value"><?= money($sales_today) ?></div>
    </a>
    <a class="stat-card" href="<?= url('/admin/reports/sales') ?>">
        <div class="stat-label">Sales this month</div>
        <div class="stat-value"><?= money($sales_month) ?></div>
    </a>
    <?php foreach (array_slice($attentionCards, 0, 2) as $card): ?>
    <a class="stat-card <?= $card[3] ?>" href="<?= url($card[2]) ?>">
        <div class="stat-label"><?= e($card[0]) ?></div>
        <div class="stat-value"><?= (int) $card[1] ?></div>
    </a>
    <?php endforeach; ?>
</div>

<div class="stat-grid cols-3">
    <?php foreach (array_slice($attentionCards, 2) as $card): ?>
    <a class="stat-card <?= $card[3] ?>" href="<?= url($card[2]) ?>">
        <div class="stat-label"><?= e($card[0]) ?></div>
        <div class="stat-value"><?= (int) $card[1] ?></div>
    </a>
    <?php endforeach; ?>
</div>

<div class="dash-two">
    <section class="panel">
        <div class="panel-header"><h2><i data-lucide="shopping-cart"></i> Online orders by status</h2></div>
        <div class="count-list">
            <?php foreach ($order_counts as $status => $count): ?>
            <a class="count-row" href="<?= url('/admin/orders?status=' . urlencode($status)) ?>">
                <span><span class="badge <?= $orderBadge[$status] ?? 'badge-gray' ?>"><?= e($statusText($status)) ?></span></span>
                <b><?= (int) $count ?></b>
            </a>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="panel">
        <div class="panel-header"><h2><i data-lucide="users"></i> Active users by role</h2></div>
        <div class="count-list">
            <?php foreach ($roleNames as $role => $name): ?>
            <a class="count-row" href="<?= url('/admin/accounts?role=' . urlencode($role) . '&status=' . Status::USER_ACTIVE) ?>">
                <span><?= e($name) ?></span>
                <b><?= (int) ($users_by_role[$role] ?? 0) ?></b>
            </a>
            <?php endforeach; ?>
        </div>
    </section>
</div>

<div class="dash-two">
    <section class="panel">
        <div class="panel-header">
            <h2><i data-lucide="clock"></i> Recent orders</h2>
            <a class="panel-link" href="<?= url('/admin/orders') ?>">All orders</a>
        </div>
        <div class="ui-table-wrap">
        <table class="data-table">
            <thead><tr><th>Order</th><th>Customer</th><th>Total</th><th>Status</th></tr></thead>
            <tbody>
                <?php if (empty($recent_orders)): ?>
                <tr><td colspan="4" class="empty-row">No orders yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($recent_orders as $order): ?>
                <tr>
                    <td>
                        <a class="order-ref" href="<?= url('/admin/orders/detail?id=' . (int) $order['order_id']) ?>"><?= e($order['order_reference']) ?></a>
                        <div class="u-sub"><?= e(dt($order['created_at'], 'M d, g:i a')) ?></div>
                    </td>
                    <td><?= e($order['customer_name']) ?><div class="u-sub">NIC <?= e(masked_nic($order['customer_nic'] ?? null)) ?></div></td>
                    <td class="nowrap"><?= money($order['total_amount']) ?></td>
                    <td><span class="badge <?= $orderBadge[$order['status']] ?? 'badge-gray' ?>"><?= e($statusText($order['status'])) ?></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </section>

    <section class="panel">
        <div class="panel-header">
            <h2><i data-lucide="scroll-text"></i> Recent activity</h2>
            <a class="panel-link" href="<?= url('/admin/audit-logs') ?>">Audit Logs</a>
        </div>
        <div class="ui-table-wrap">
        <table class="data-table">
            <thead><tr><th>When</th><th>Who</th><th>What</th></tr></thead>
            <tbody>
                <?php if (empty($recent_logs)): ?>
                <tr><td colspan="3" class="empty-row">No activity recorded yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($recent_logs as $log): ?>
                <tr>
                    <td class="nowrap u-sub"><?= e(dt($log['created_at'], 'M d, g:i a')) ?></td>
                    <td><?= e($log['full_name']) ?><div class="u-sub"><?= e($statusText($log['role'])) ?></div></td>
                    <td class="log-text"><?= e($log['description'] ?? $statusText($log['action'])) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </section>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
