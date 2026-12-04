<?php
/*
 * Printable invoice (no sidebar). Expects: $order, $items (with batches
 * once preparing). "Print / Save as PDF" is the browser's print dialog
 * (window.print()); the @media print block in invoice.css hides the
 * buttons. No PDF library.
 */
$o = $order;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice <?= e($o['order_reference']) ?> - PharmaSync</title>
    <?php require APP_PATH . '/views/partials/shared_head.php'; ?>
    <link rel="stylesheet" href="<?= e(role_css(Status::ROLE_PHARMACIST, 'invoice.css')) ?>">
</head>
<body>
<div class="invoice">
    <div class="invoice-actions">
        <button type="button" onclick="window.print()">Print / Save as PDF</button>
        <a href="<?= e(url('/pharmacist/orders/' . (int) $o['order_id'])) ?>">Back to the order</a>
    </div>

    <header class="invoice-head">
        <div>
            <h1><?= e(STORE_NAME) ?></h1>
            <p><?= e(STORE_ADDRESS) ?> &middot; <?= e(STORE_PHONE) ?></p>
        </div>
        <div class="invoice-ref">
            <strong>INVOICE</strong><br>
            <?= e($o['order_reference']) ?><br>
            Placed <?= e(dt($o['created_at'])) ?><br>
            Status: <?= e(str_replace('_', ' ', $o['status'])) ?>
        </div>
    </header>

    <table class="invoice-info">
        <tr><th>Customer</th><td><?= e($o['customer_name']) ?>, <?= e($o['customer_phone']) ?> &middot; NIC <?= e(masked_nic($o['customer_nic'] ?? null)) ?></td></tr>
        <tr><th>For</th><td><?= e(PharmacistOrder::patientLabel($o)) ?></td></tr>
        <tr><th>Type</th><td><?= e($o['delivery_method'] === Status::METHOD_DELIVERY ? 'Home delivery: ' . ($o['delivery_address'] ?? '') : 'Store pickup') ?></td></tr>
        <?php if (pickup_label($o) !== null): ?><tr><th>Scheduled pickup</th><td><?= e(pickup_label($o)) ?></td></tr><?php endif; ?>
        <?php if ($o['prescription_id'] !== null): ?>
            <tr><th>Prescription</th><td>#RX-<?= (int) $o['prescription_id'] ?></td></tr>
        <?php endif; ?>
        <tr><th>Payment</th><td><?= e(($o['payment_method'] ?? 'No payment recorded') . ' - ' . ($o['payment_status'] ?? '')) ?><?= $o['collected_at'] !== null ? ', collected ' . e(dt($o['collected_at'])) : '' ?></td></tr>
    </table>

    <div class="ui-table-wrap">
    <table class="invoice-items">
        <thead>
            <tr><th>Medicine</th><th>Batch</th><th>Expiry</th><th class="num">Qty</th><th class="num">Unit price</th><th class="num">Amount</th></tr>
        </thead>
        <tbody>
            <?php foreach ($items as $item): ?>
                <tr>
                    <td><?= e($item['medicine_name']) ?></td>
                    <td><?= e($item['batch_number'] ?? '—') ?></td>
                    <td><?= $item['expiry_date'] !== null ? e(dt($item['expiry_date'], 'd M Y')) : '—' ?></td>
                    <td class="num"><?= (int) $item['quantity'] ?></td>
                    <td class="num"><?= e(money($item['unit_price'])) ?></td>
                    <td class="num"><?= e(money($item['subtotal'])) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr><td colspan="5">Subtotal</td><td class="num"><?= e(money($o['subtotal'])) ?></td></tr>
            <tr><td colspan="5">Delivery fee</td><td class="num"><?= e(money($o['delivery_fee'])) ?></td></tr>
            <?php if ((float) $o['discount'] > 0): ?><tr><td colspan="5">Promo discount (<?= e($o['promo_code']) ?>)</td><td class="num">- <?= e(money($o['discount'])) ?></td></tr><?php endif; ?>
            <tr><td colspan="5">Tax</td><td class="num"><?= e(money($o['tax'])) ?></td></tr>
            <tr class="total"><td colspan="5">Total</td><td class="num"><?= e(money($o['total_amount'])) ?></td></tr>
        </tfoot>
    </table>
    </div>

    <p class="invoice-foot">Thank you for choosing PharmaSync.</p>
</div>
</body>
</html>
