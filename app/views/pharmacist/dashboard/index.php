<?php
/*
 * Pharmacist dashboard. Expects: $pendingPrescriptions, $orders
 * ([status => count]), $salesToday / $salesMonth (['sales', 'total']),
 * $lowStock, $recentOrders. Every number comes from the database and
 * every card links to the screen that lists the same rows.
 */
$cards = [
    ['Pending prescriptions', $pendingPrescriptions, '/pharmacist/prescriptions?status=' . Status::RX_PENDING, 'clipboard-list', 'icon-pending'],
    ['Orders waiting for review', $orders[Status::ORDER_PENDING_REVIEW], '/pharmacist/orders?status=' . Status::ORDER_PENDING_REVIEW, 'inbox', 'icon-pending'],
    ['Approved, not started', $orders[Status::ORDER_APPROVED], '/pharmacist/orders?status=' . Status::ORDER_APPROVED, 'check-circle', 'icon-approved'],
    ['Being prepared', $orders[Status::ORDER_PREPARING], '/pharmacist/orders?status=' . Status::ORDER_PREPARING, 'package', 'icon-approved'],
    ['Ready for pickup', $orders[Status::ORDER_READY_FOR_PICKUP], '/pharmacist/pickup', 'hand-coins', 'icon-sales'],
    ['Ready for dispatch', $orders[Status::ORDER_READY_FOR_DISPATCH], '/pharmacist/orders?status=' . Status::ORDER_READY_FOR_DISPATCH, 'truck', 'icon-sales'],
    ['Low-stock medicines', $lowStock, '/pharmacist/medicines?stock=low', 'triangle-alert', 'icon-rejected'],
];
?>
<div class="metrics-grid db-grid">
    <?php foreach ($cards as [$label, $value, $link, $icon, $tone]): ?>
        <a href="<?= e(url($link)) ?>" class="card metric-card db-link">
            <div>
                <p class="metric-label"><?= e($label) ?></p>
                <h3 class="metric-value"><?= (int) $value ?></h3>
            </div>
            <div class="metric-icon <?= e($tone) ?>"><i data-lucide="<?= e($icon) ?>"></i></div>
        </a>
    <?php endforeach; ?>
    <a href="<?= e(url('/pharmacist/history')) ?>" class="card metric-card db-link">
        <div>
            <p class="metric-label">Counter sales today</p>
            <h3 class="metric-value"><?= e(money($salesToday['total'])) ?></h3>
            <p class="db-sub"><?= (int) $salesToday['sales'] ?> sale<?= $salesToday['sales'] === 1 ? '' : 's' ?> &middot; this month <?= e(money($salesMonth['total'])) ?> (<?= (int) $salesMonth['sales'] ?>)</p>
        </div>
        <div class="metric-icon icon-sales"><i data-lucide="banknote"></i></div>
    </a>
</div>

<div class="card db-recent">
    <div class="widget-header">
        <h3>Recent online orders</h3>
        <a href="<?= e(url('/pharmacist/orders')) ?>" class="view-all">View all</a>
    </div>
    <?php if (empty($recentOrders)): ?>
        <p class="db-empty">No online orders yet.</p>
    <?php else: ?>
        <div class="table-wrapper">
            <div class="ui-table-wrap">
            <table>
                <thead><tr><th>Reference</th><th>Customer</th><th>Type</th><th>Total</th><th>Status</th><th>Placed</th></tr></thead>
                <tbody>
                    <?php foreach ($recentOrders as $o): ?>
                        <tr>
                            <td><a href="<?= e(url('/pharmacist/orders/' . (int) $o['order_id'])) ?>" class="db-ref"><?= e($o['order_reference']) ?></a></td>
                            <td><?= e($o['customer_name']) ?> &middot; NIC <?= e(masked_nic($o['customer_nic'] ?? null)) ?></td>
                            <td><?= e($o['delivery_method']) ?></td>
                            <td><?= e(money($o['total_amount'])) ?></td>
                            <td><?= e(str_replace('_', ' ', $o['status'])) ?></td>
                            <td><?= e(dt($o['created_at'], 'M d, h:i A')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>
    <?php endif; ?>
</div>
