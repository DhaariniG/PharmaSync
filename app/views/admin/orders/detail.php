<?php
/**
 * Order detail (monitor only). Variables: $order, $items, $payments,
 * $delivery (or null), $issues. No write controls on this screen.
 *
 * The schema has no separate rejection / cancellation reason column, so
 * online_orders.notes is shown (the Pharmacist / Customer steps write the
 * reason there).
 */
require __DIR__ . '/../partials/badges.php';
$itemsTotal = 0;
foreach ($items as $item) {
    $itemsTotal += (float) $item['subtotal'];
}
$stopped = in_array($order['status'], [Status::ORDER_REJECTED, Status::ORDER_CANCELLED], true);
require __DIR__ . '/../partials/layout_top.php';
?>

<a class="back-link" href="<?= url('/admin/orders') ?>"><i data-lucide="arrow-left"></i> Back to Orders</a>

<div class="page-head">
    <div>
        <h1>Order <?= e($order['order_reference']) ?></h1>
        <p>Placed <?= e(dt($order['created_at'], 'M d, Y g:i a')) ?> &middot; <?= e($order['delivery_method']) ?>
           &middot; last updated <?= e(dt($order['updated_at'], 'M d, Y g:i a')) ?></p>
    </div>
    <span class="badge <?= $orderBadge[$order['status']] ?? 'badge-gray' ?> badge-lg"><?= e($statusText($order['status'])) ?></span>
</div>

<?php if ($stopped): ?>
<div class="callout-critical">
    <i data-lucide="circle-x"></i>
    <div>
        <div class="t">This order was <?= e(strtolower($order['status'])) ?></div>
        <div class="b">Reason / notes: <?= e($order['notes'] ?: 'No reason was recorded.') ?></div>
    </div>
</div>
<?php endif; ?>

<div class="detail-grid">
    <div>
        <section class="panel">
            <div class="panel-header"><h2><i data-lucide="pill"></i> Items</h2></div>
            <div class="ui-table-wrap">
            <table class="data-table">
                <thead>
                    <tr><th>Medicine</th><th>Batch</th><th>Qty</th><th>Unit Price</th><th>Subtotal</th></tr>
                </thead>
                <tbody>
                    <?php if (empty($items)): ?>
                    <tr><td colspan="5" class="empty-row">This order has no items.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($items as $item): ?>
                    <tr>
                        <td>
                            <div class="u-name"><?= e($item['medicine_name']) ?></div>
                            <?php if ($item['requires_prescription']): ?><div class="u-sub">Prescription item</div><?php endif; ?>
                        </td>
                        <td>
                            <?php if ($item['batch_number']): ?>
                                <?= e($item['batch_number']) ?>
                                <div class="u-sub">exp. <?= e(dt($item['expiry_date'], 'M d, Y')) ?></div>
                            <?php else: ?>
                                <span class="u-sub">Not allocated yet</span>
                            <?php endif; ?>
                        </td>
                        <td><?= (int) $item['quantity'] ?></td>
                        <td class="nowrap"><?= money($item['unit_price']) ?></td>
                        <td class="nowrap"><?= money($item['subtotal']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <div class="detail-section totals">
                <div class="detail-row"><span class="k">Items</span><span class="v"><?= money($itemsTotal) ?></span></div>
                <div class="detail-row"><span class="k">Subtotal (order)</span><span class="v"><?= money($order['subtotal']) ?></span></div>
                <div class="detail-row"><span class="k">Delivery fee</span><span class="v"><?= money($order['delivery_fee']) ?></span></div>
                <?php if ((float) $order['discount'] > 0): ?><div class="detail-row"><span class="k">Promo discount (<?= e($order['promo_code']) ?>)</span><span class="v">- <?= e(money($order['discount'])) ?></span></div><?php endif; ?>
                <div class="detail-row"><span class="k">Tax</span><span class="v"><?= money($order['tax']) ?></span></div>
                <div class="detail-row grand"><span class="k">Total</span><span class="v"><?= money($order['total_amount']) ?></span></div>
            </div>
        </section>

        <section class="panel section-gap">
            <div class="panel-header"><h2><i data-lucide="credit-card"></i> Payments</h2></div>
            <div class="ui-table-wrap">
            <table class="data-table">
                <thead>
                    <tr><th>Date</th><th>Method</th><th>Reference</th><th>Amount</th><th>Status</th><th>Collected</th></tr>
                </thead>
                <tbody>
                    <?php if (empty($payments)): ?>
                    <tr><td colspan="6" class="empty-row">No payment has been recorded for this order.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($payments as $payment): ?>
                    <tr>
                        <td class="nowrap"><?= e(dt($payment['payment_date'], 'M d, Y g:i a')) ?></td>
                        <td><?= e($statusText($payment['payment_method'])) ?></td>
                        <td><?= e($payment['transaction_reference'] ?? '-') ?></td>
                        <td class="nowrap"><?= money($payment['amount']) ?></td>
                        <td><span class="badge <?= $paymentBadge[$payment['payment_status']] ?? 'badge-gray' ?>"><?= e($payment['payment_status']) ?></span></td>
                        <td>
                            <?php if ($payment['collected_by_name']): ?>
                                <?= e($payment['collected_by_name']) ?>
                                <div class="u-sub"><?= e(dt($payment['collected_at'], 'M d, Y g:i a')) ?></div>
                            <?php else: ?>
                                <span class="u-sub">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php foreach ($payments as $payment): ?>
                <?php foreach (PharmacistOrder::refundDueLines($payment['notes']) as $refundLine): ?>
                    <p class="refund-due"><b><?= e($refundLine) ?></b></p>
                <?php endforeach; ?>
            <?php endforeach; ?>
            <?php foreach ($paymentIssues as $issue): ?>
                <p class="refund-due"><b><?= e(str_replace('_', ' ', $issue['issue_type']) . ' ' . money($issue['amount']) . ' (' . $issue['status'] . ')') ?></b>
                    <?= e($issue['details']) ?> <a href="<?= url('/admin/payment-issues') ?>">Payment Issues</a></p>
            <?php endforeach; ?>
        </section>
    </div>

    <aside>
        <section class="panel">
            <div class="panel-header"><h2><i data-lucide="user"></i> Customer</h2></div>
            <div class="detail-section">
                <div class="detail-row"><span class="k">Name</span><span class="v"><?= e($order['customer_name']) ?></span></div>
                <div class="detail-row"><span class="k">NIC</span><span class="v"><?= e(masked_nic($order['customer_nic'] ?? null)) ?></span></div>
                <div class="detail-row"><span class="k">Email</span><span class="v"><?= e($order['customer_email'] ?: 'Not provided') ?></span></div>
                <div class="detail-row"><span class="k">Phone</span><span class="v"><?= e($order['customer_phone']) ?></span></div>
                <div class="detail-row">
                    <span class="k">Ordered for</span>
                    <span class="v">
                        <?= $order['family_member_name']
                            ? e($order['family_member_name'] . ' (' . $order['family_member_relationship'] . ')')
                            : 'The account holder' ?>
                    </span>
                </div>
                <?php if ($order['prescription_id']): ?>
                <div class="detail-row"><span class="k">Prescription</span><span class="v">#<?= (int) $order['prescription_id'] ?></span></div>
                <?php endif; ?>
                <?php if (!$stopped && $order['notes']): ?>
                <div class="detail-row"><span class="k">Notes</span><span class="v"><?= e($order['notes']) ?></span></div>
                <?php endif; ?>
            </div>
        </section>

        <section class="panel section-gap">
            <div class="panel-header"><h2><i data-lucide="truck"></i> Delivery</h2></div>
            <div class="detail-section">
                <?php if ($order['delivery_method'] !== Status::METHOD_DELIVERY): ?>
                    <?php if (pickup_label($order) !== null): ?><p><strong>Scheduled pickup:</strong> <?= e(pickup_label($order)) ?></p><?php endif; ?>
                    <?php if (!empty($order['pickup_verified_at'])): ?><p><strong>Collection verified:</strong> <?= e(dt($order['pickup_verified_at'])) ?></p><?php endif; ?>
                    <p class="muted-note">Pickup order: collected at the pharmacy, no delivery.</p>
                <?php else: ?>
                    <div class="detail-row"><span class="k">Address</span><span class="v"><?= e($order['delivery_address'] ?? '-') ?></span></div>
                    <?php if (!$delivery): ?>
                        <p class="muted-note">No delivery record yet. It is created when the order is Ready for dispatch.</p>
                    <?php else: ?>
                        <div class="detail-row">
                            <span class="k">Status</span>
                            <span class="v"><span class="badge <?= $deliveryBadge[$delivery['status']] ?? 'badge-gray' ?>"><?= e($statusText($delivery['status'])) ?></span></span>
                        </div>
                        <div class="detail-row"><span class="k">Delivery Partner</span><span class="v"><?= e($delivery['partner_name'] ?? 'Not assigned') ?></span></div>
                        <div class="detail-row"><span class="k">Assigned</span><span class="v"><?= e(dt($delivery['assigned_at'], 'M d, Y g:i a')) ?></span></div>
                        <div class="detail-row"><span class="k">Delivered</span><span class="v"><?= e(dt($delivery['delivered_at'], 'M d, Y g:i a')) ?></span></div>
                        <a class="panel-footer-link" href="<?= url('/admin/deliveries/detail?id=' . (int) $delivery['delivery_id']) ?>">Open delivery #<?= (int) $delivery['delivery_id'] ?></a>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
            <?php if ($issues): ?>
            <div class="detail-section">
                <h3>Delivery issues</h3>
                <?php foreach ($issues as $issue): ?>
                    <div class="issue">
                        <b><?= e($statusText($issue['issue_type'])) ?></b>
                        <span class="u-sub"><?= e(dt($issue['reported_at'], 'M d, Y g:i a')) ?> by <?= e($issue['reported_by_name']) ?></span>
                        <div><?= e($issue['description'] ?? '') ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </section>
    </aside>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
