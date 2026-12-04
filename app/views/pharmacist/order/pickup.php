<?php
/*
 * Pickup handover. Expects: $orders (Ready_for_pickup, matching $q), $q.
 * Handing over completes the order. It records a cash payment; an order
 * already paid online has nothing to collect.
 */
?>
<div class="pu-card">
    <h3>Ready for pickup</h3>
    <form method="GET" action="<?= e(url('/pharmacist/pickup')) ?>" class="pu-search">
        <input type="text" name="q" value="<?= e($q) ?>" placeholder="Order reference or customer name">
        <button type="submit" class="pu-btn">Search</button>
        <?php if ($q !== ''): ?><a href="<?= e(url('/pharmacist/pickup')) ?>" class="pu-link">Clear</a><?php endif; ?>
    </form>

    <?php if (empty($orders)): ?>
        <p class="pu-empty"><?= $q === '' ? 'No orders are waiting for pickup.' : 'No ready pickup order matches "' . e($q) . '".' ?></p>
    <?php endif; ?>

    <?php foreach ($orders as $o): ?>
        <?php $forMember = $o['member_name'] !== null && $o['member_relationship'] !== Status::RELATIONSHIP_SELF; ?>
        <div class="pu-row">
            <div class="pu-info">
                <a href="<?= e(url('/pharmacist/orders/' . (int) $o['order_id'])) ?>" class="pu-ref"><?= e($o['order_reference']) ?></a>
                <div><?= e($o['customer_name']) ?> &middot; NIC <?= e(masked_nic($o['customer_nic'] ?? null)) ?><?= $forMember ? ' &middot; for ' . e($o['member_name']) : '' ?> &middot; <?= e($o['customer_phone']) ?></div>
                <?php if (pickup_label($o) !== null): ?><div class="pu-muted"><strong>Scheduled pickup: <?= e(pickup_label($o)) ?></strong></div><?php endif; ?>
                <div class="pu-muted">Ready since <?= e(dt($o['updated_at'])) ?> &middot; <?= e(($o['payment_method'] ?? 'No payment') . ' ' . ($o['payment_status'] ?? '')) ?></div>
                <?php if ($o['payment_status'] === Status::PAYMENT_SUCCESSFUL): ?>
                    <div class="pu-muted"><strong>Paid online, nothing to collect</strong></div>
                <?php endif; ?>
            </div>
            <form method="POST" action="<?= e(url('/pharmacist/orders/' . (int) $o['order_id'] . '/handover')) ?>" class="pu-form">
                <?= csrf_field() ?>
                <input type="text" name="pickup_code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="off" required aria-label="Six-digit collection code" placeholder="6-digit collection code">
                <input type="text" name="representative" maxlength="100" placeholder="Collected by (if not the customer)">
                <?php if ($o['payment_method'] !== null && PharmacistOrder::collectsCash($o)): ?>
                    <button type="submit" class="pu-btn">Hand over &middot; take <?= e(money($o['total_amount'])) ?></button>
                <?php else: ?>
                    <button type="submit" class="pu-btn">Hand over</button>
                <?php endif; ?>
            </form>
        </div>
    <?php endforeach; ?>
</div>
