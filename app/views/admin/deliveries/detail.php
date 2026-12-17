<?php
/**
 * Delivery detail. Variables: $delivery, $cod (Cash payment or null),
 * $issues, $can_assign (Pending, Failed, Assigned or Accepted).
 */
require __DIR__ . '/../partials/badges.php';
require __DIR__ . '/../partials/layout_top.php';
?>

<a class="back-link" href="<?= url('/admin/deliveries') ?>"><i data-lucide="arrow-left"></i> Back to Deliveries</a>

<div class="page-head">
    <div>
        <h1>Delivery #<?= (int) $delivery['delivery_id'] ?></h1>
        <p>Order <a class="order-ref" href="<?= url('/admin/orders/detail?id=' . (int) $delivery['order_id']) ?>"><?= e($delivery['order_reference']) ?></a>
           &middot; order status <?= e($statusText($delivery['order_status'])) ?></p>
    </div>
    <div class="page-head-actions">
        <span class="badge <?= $deliveryBadge[$delivery['status']] ?? 'badge-gray' ?> badge-lg"><?= e($statusText($delivery['status'])) ?></span>
        <?php if ($can_assign): ?>
            <a class="btn btn-primary" href="<?= url('/admin/deliveries/create?delivery_id=' . (int) $delivery['delivery_id']) ?>">
                <i data-lucide="user-plus"></i> <?= $delivery['status'] === Status::DELIVERY_PENDING ? 'Assign' : 'Re-assign' ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="detail-grid">
    <div>
        <section class="panel">
            <div class="panel-header"><h2><i data-lucide="map-pin"></i> Order and customer</h2></div>
            <div class="detail-section">
                <div class="detail-row"><span class="k">Customer</span><span class="v"><?= e($delivery['customer_name']) ?></span></div>
                <div class="detail-row"><span class="k">NIC</span><span class="v"><?= e(masked_nic($delivery['customer_nic'] ?? null)) ?></span></div>
                <div class="detail-row"><span class="k">Customer email</span><span class="v"><?= e($delivery['customer_email'] ?: 'Not provided') ?></span></div>
                <div class="detail-row"><span class="k">Contact number</span><span class="v"><?= e($delivery['contact_number']) ?></span></div>
                <div class="detail-row"><span class="k">Address</span><span class="v"><?= e($delivery['delivery_address'] ?? '-') ?></span></div>
                <div class="detail-row"><span class="k">Order total</span><span class="v"><?= money($delivery['total_amount']) ?></span></div>
                <div class="detail-row"><span class="k">Order placed</span><span class="v"><?= e(dt($delivery['order_created_at'], 'M d, Y g:i a')) ?></span></div>
                <?php if ($delivery['notes']): ?>
                <div class="detail-row"><span class="k">Notes</span><span class="v"><?= e($delivery['notes']) ?></span></div>
                <?php endif; ?>
            </div>
        </section>

        <section class="panel section-gap">
            <div class="panel-header"><h2><i data-lucide="alert-triangle"></i> Delivery issues</h2></div>
            <div class="ui-table-wrap">
            <table class="data-table">
                <thead><tr><th>Reported</th><th>Type</th><th>Description</th><th>By</th></tr></thead>
                <tbody>
                    <?php if (empty($issues)): ?>
                    <tr><td colspan="4" class="empty-row">No issues were reported for this delivery.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($issues as $issue): ?>
                    <tr>
                        <td class="nowrap"><?= e(dt($issue['reported_at'], 'M d, Y g:i a')) ?></td>
                        <td><span class="badge badge-red"><?= e($statusText($issue['issue_type'])) ?></span></td>
                        <td><?= e($issue['description'] ?? '') ?></td>
                        <td><?= e($issue['reported_by_name']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </section>
    </div>

    <aside>
        <section class="panel">
            <div class="panel-header"><h2><i data-lucide="truck"></i> Delivery Partner</h2></div>
            <div class="detail-section">
                <?php if ($delivery['partner_name']): ?>
                    <div class="detail-row"><span class="k">Name</span><span class="v"><?= e($delivery['partner_name']) ?></span></div>
                    <div class="detail-row"><span class="k">Phone</span><span class="v"><?= e($delivery['partner_phone']) ?></span></div>
                    <div class="detail-row"><span class="k">Vehicle</span><span class="v"><?= e($statusText($delivery['vehicle_type'] ?? '-') . ' ' . ($delivery['vehicle_number'] ?? '')) ?></span></div>
                    <div class="detail-row"><span class="k">Assigned by</span><span class="v"><?= e($delivery['assigned_by_name'] ?? '-') ?></span></div>
                <?php else: ?>
                    <p class="muted-note">No Delivery Partner assigned yet.</p>
                <?php endif; ?>
            </div>
            <div class="detail-section">
                <h3>Timeline</h3>
                <div class="detail-row"><span class="k">Created</span><span class="v"><?= e(dt($delivery['created_at'], 'M d, Y g:i a')) ?></span></div>
                <div class="detail-row"><span class="k">Assigned</span><span class="v"><?= e(dt($delivery['assigned_at'], 'M d, Y g:i a')) ?></span></div>
                <div class="detail-row"><span class="k">Delivered</span><span class="v"><?= e(dt($delivery['delivered_at'], 'M d, Y g:i a')) ?></span></div>
            </div>
        </section>

        <section class="panel section-gap">
            <div class="panel-header"><h2><i data-lucide="banknote"></i> Cash on Delivery</h2></div>
            <div class="detail-section">
                <?php if (!$cod): ?>
                    <p class="muted-note">Not a Cash on Delivery order (paid another way).</p>
                <?php else: ?>
                    <div class="detail-row">
                        <span class="k">Payment</span>
                        <span class="v"><span class="badge <?= $paymentBadge[$cod['payment_status']] ?? 'badge-gray' ?>"><?= e($cod['payment_status']) ?></span></span>
                    </div>
                    <div class="detail-row"><span class="k">Amount</span><span class="v"><?= money($cod['amount']) ?></span></div>
                    <div class="detail-row"><span class="k">Collected by</span><span class="v"><?= e($cod['collected_by_name'] ?? 'Not yet') ?></span></div>
                    <div class="detail-row"><span class="k">Collected at</span><span class="v"><?= e(dt($cod['collected_at'], 'M d, Y g:i a')) ?></span></div>
                <?php endif; ?>
            </div>
        </section>
    </aside>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
