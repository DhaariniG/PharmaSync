<?php
/*
 * Printable receipt (no sidebar). Expects: $order, $items.
 * "Print / Save as PDF" uses the browser's own print dialog
 * (window.print()); the @media print block in receipt.css hides the
 * buttons. No PDF library.
 */
$o = $order;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt <?= e($o['order_reference']) ?> - PharmaSync</title>
    <?php require APP_PATH . '/views/partials/shared_head.php'; ?>
    <link rel="stylesheet" href="<?= e(asset('assets/css/Customer/receipt.css')) ?>">
</head>
<body>
<div class="receipt">
    <div class="receipt-actions">
        <button type="button" onclick="window.print()">Print / Save as PDF</button>
        <a href="<?= e(url('/customer/orders/' . (int) $o['order_id'])) ?>">Back to the order</a>
    </div>

    <header class="receipt-head">
        <div>
            <h1><?= e(STORE_NAME) ?></h1>
            <p><?= e(STORE_ADDRESS) ?> &middot; <?= e(STORE_PHONE) ?></p>
        </div>
        <div class="receipt-ref">
            <strong>Receipt</strong><br>
            <?= e($o['order_reference']) ?><br>
            <?= e(dt($o['created_at'])) ?>
        </div>
    </header>

    <table class="receipt-info">
        <tr><th>Customer</th><td><?= e(Session::name() ?? '') ?></td></tr>
        <tr><th>For</th><td><?= e(CustomerOrder::whoFor($o)) ?></td></tr>
        <tr><th>Received by</th><td><?= e($o['delivery_method'] === Status::METHOD_DELIVERY ? 'Home delivery: ' . ($o['delivery_address'] ?? '') : 'Store pickup') ?></td></tr>
        <?php if (pickup_label($o) !== null): ?><tr><th>Scheduled pickup</th><td><?= e(pickup_label($o)) ?></td></tr><?php endif; ?>
        <tr><th>Order status</th><td><?= e(CustomerOrder::label($o['status'])) ?></td></tr>
        <tr><th>Payment</th><td><?= e(CustomerOrder::paymentMethodLabel($o)) ?> &middot; <?= e(CustomerOrder::paymentLabel($o['payment_status'], $o['payment_method'])) ?></td></tr>
        <?php if (!empty($o['transaction_reference'])): ?>
          <tr><th>Transaction reference</th><td><?= e($o['transaction_reference']) ?></td></tr>
        <?php endif; ?>
        <?php if ($o['payment_status'] === Status::PAYMENT_SUCCESSFUL && $o['paid_at'] !== null): ?>
          <tr><th>Paid on</th><td><?= e(dt($o['paid_at'])) ?><?= !empty($o['payment_notes']) ? ' (' . e($o['payment_notes']) . ')' : '' ?></td></tr>
        <?php endif; ?>
        <?php if ($o['prescription_id'] !== null): ?>
            <tr><th>Prescription</th><td>#<?= (int) $o['prescription_id'] ?></td></tr>
        <?php endif; ?>
    </table>

    <table class="receipt-items">
        <thead>
            <tr><th>Medicine</th><th class="num">Price</th><th class="num">Qty</th><th class="num">Total</th></tr>
        </thead>
        <tbody>
            <?php foreach ($items as $item): ?>
                <tr>
                    <td><?= e($item['name']) ?></td>
                    <td class="num"><?= e(money($item['unit_price'])) ?></td>
                    <td class="num"><?= (int) $item['quantity'] ?></td>
                    <td class="num"><?= e(money($item['subtotal'])) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr><td colspan="3">Subtotal</td><td class="num"><?= e(money($o['subtotal'])) ?></td></tr>
            <tr><td colspan="3">Delivery fee</td><td class="num"><?= e(money($o['delivery_fee'])) ?></td></tr>
            <?php if ((float) $o['discount'] > 0): ?><tr><td colspan="3">Promo discount (<?= e($o['promo_code']) ?>)</td><td class="num">- <?= e(money($o['discount'])) ?></td></tr><?php endif; ?>
            <tr><td colspan="3">Tax</td><td class="num"><?= e(money($o['tax'])) ?></td></tr>
            <tr class="total"><td colspan="3">Total</td><td class="num"><?= e(money($o['total_amount'])) ?></td></tr>
        </tfoot>
    </table>

    <p class="receipt-foot">Thank you for choosing PharmaSync. Keep this receipt for your records.</p>
</div>
</body>
</html>
