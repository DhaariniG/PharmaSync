<?php
/**
 * Assign Delivery (the old static "New Shipment" screen).
 * Variables: $assignable (Pending, Failed, Assigned, Accepted deliveries),
 * $partners (Active Delivery Partners with their open deliveries), $missing
 * (Ready_for_dispatch orders with no delivery row), $selected_id (pre-selected
 * delivery).
 *
 * Deliveries are never made up here: the Admin picks an existing delivery.
 * Delivered / In_transit deliveries are not offered (and the model refuses
 * them anyway). Only a waiting delivery is pre-selected, so a delivery that
 * a partner holds is never moved by accident.
 */
require __DIR__ . '/../partials/badges.php';
require __DIR__ . '/../partials/layout_top.php';
?>

<a class="back-link" href="<?= url('/admin/deliveries') ?>"><i data-lucide="arrow-left"></i> Back to Deliveries</a>

<div class="page-head">
    <div>
        <h1>Assign Delivery</h1>
        <p>Pick a delivery, then an Active Delivery Partner. The partner is notified.</p>
    </div>
</div>

<form class="panel" method="post" action="<?= url('/admin/deliveries/assign') ?>">
    <?= csrf_field() ?>
    <div class="panel-header"><h2><i data-lucide="package"></i> 1. Delivery</h2></div>
    <p class="readonly-note">Assigned and Accepted deliveries can be moved if the current partner cannot do them. If one is Accepted, check with that partner first: they may already have the parcel. A delivery In transit cannot be moved.</p>
    <div class="ui-table-wrap">
    <table class="data-table">
        <thead>
            <tr><th></th><th>Order Ref</th><th>Customer</th><th>Address</th><th>Status</th><th>Current or last partner</th><th>Created</th></tr>
        </thead>
        <tbody>
            <?php if (empty($assignable)): ?>
            <tr><td colspan="7" class="empty-row">No delivery can be assigned right now.</td></tr>
            <?php endif; ?>
            <?php foreach ($assignable as $i => $delivery): ?>
            <?php $checked = $selected_id
                ? $selected_id === (int) $delivery['delivery_id']
                : $i === 0 && in_array($delivery['status'], AdminDelivery::WAITING_STATUSES, true); ?>
            <tr>
                <td><input type="radio" name="delivery_id" value="<?= (int) $delivery['delivery_id'] ?>"
                           id="d<?= (int) $delivery['delivery_id'] ?>" <?= $checked ? 'checked' : '' ?> required></td>
                <td><label for="d<?= (int) $delivery['delivery_id'] ?>" class="order-ref"><?= e($delivery['order_reference']) ?></label></td>
                <td><?= e($delivery['customer_name']) ?><div class="u-sub">NIC <?= e(masked_nic($delivery['customer_nic'] ?? null)) ?></div></td>
                <td class="addr"><?= e($delivery['delivery_address'] ?? '-') ?></td>
                <td><span class="badge <?= $deliveryBadge[$delivery['status']] ?? 'badge-gray' ?>"><?= e($statusText($delivery['status'])) ?></span></td>
                <td><?= $delivery['partner_name'] ? e($delivery['partner_name']) : '<span class="u-sub">-</span>' ?></td>
                <td class="nowrap"><?= e(dt($delivery['created_at'], 'M d, Y')) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <div class="panel-header"><h2><i data-lucide="truck"></i> 2. Delivery Partner</h2></div>
    <div class="ui-table-wrap">
    <table class="data-table">
        <thead>
            <tr><th></th><th>Name</th><th>Phone</th><th>Vehicle</th><th>Availability</th><th>Open deliveries</th></tr>
        </thead>
        <tbody>
            <?php if (empty($partners)): ?>
            <tr><td colspan="6" class="empty-row">There is no Active Delivery Partner. Create or reactivate one under Accounts.</td></tr>
            <?php endif; ?>
            <?php foreach ($partners as $i => $partner): ?>
            <tr>
                <td><input type="radio" name="partner_id" value="<?= (int) $partner['user_id'] ?>"
                           id="p<?= (int) $partner['user_id'] ?>" <?= $i === 0 ? 'checked' : '' ?> required></td>
                <td><label for="p<?= (int) $partner['user_id'] ?>" class="u-name"><?= e($partner['full_name']) ?></label></td>
                <td><?= e($partner['phone']) ?></td>
                <td><?= e($statusText($partner['vehicle_type'] ?? '-')) ?></td>
                <td><?= e($statusText($partner['availability_status'] ?? '-')) ?></td>
                <td><b><?= (int) $partner['open_deliveries'] ?></b></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <div class="form-actions">
        <a href="<?= url('/admin/deliveries') ?>" class="btn btn-outline">Cancel</a>
        <button type="submit" class="btn btn-primary" <?= (empty($assignable) || empty($partners)) ? 'disabled' : '' ?>>
            <i data-lucide="user-plus"></i> Assign Delivery
        </button>
    </div>
</form>

<section class="panel section-gap">
    <div class="panel-header"><h2><i data-lucide="file-plus"></i> Needs a delivery record</h2></div>
    <p class="readonly-note">Delivery orders that are Ready for dispatch but have no delivery row. Normally the Pharmacist creates it when preparing the order.</p>
    <div class="ui-table-wrap">
    <table class="data-table">
        <thead><tr><th>Order Ref</th><th>Customer</th><th>Phone</th><th>Address</th><th>Ready since</th><th></th></tr></thead>
        <tbody>
            <?php if (empty($missing)): ?>
            <tr><td colspan="6" class="empty-row">Every ready order has a delivery record.</td></tr>
            <?php endif; ?>
            <?php foreach ($missing as $order): ?>
            <tr>
                <td><a class="order-ref" href="<?= url('/admin/orders/detail?id=' . (int) $order['order_id']) ?>"><?= e($order['order_reference']) ?></a></td>
                <td><?= e($order['customer_name']) ?><div class="u-sub">NIC <?= e(masked_nic($order['customer_nic'] ?? null)) ?></div></td>
                <td><?= e($order['customer_phone']) ?></td>
                <td class="addr"><?= e($order['delivery_address'] ?? '-') ?></td>
                <td class="nowrap"><?= e(dt($order['updated_at'], 'M d, Y g:i a')) ?></td>
                <td>
                    <form class="inline-form" method="post" action="<?= url('/admin/deliveries/create-pending') ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="order_id" value="<?= (int) $order['order_id'] ?>">
                        <button type="submit" class="btn btn-outline btn-sm"><i data-lucide="plus"></i> Create Pending delivery</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</section>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
