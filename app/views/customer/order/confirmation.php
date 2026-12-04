<?php
/*
 * "Thank you" page after checkout. Expects: $order, $items, $progress.
 */
$o = $order;
?>
<div class="ps-card p-4 mb-4 text-center">
  <?= icon('circle-check', 'size-2 text-success mb-2') ?>
  <h4 class="bold mb-1">Thank you, your order is placed</h4>
  <p class="muted mb-2">Order reference <strong><?= e($o['order_reference']) ?></strong></p>
  <p class="small mb-0">A pharmacist will review it first. You can follow it under <a href="<?= e(url('/customer/orders')) ?>">My Orders</a>.</p>
</div>

<div class="row g-4">
  <div class="col-lg-8">
    <div class="ps-card p-4">
      <h6 class="bold mb-3">Summary</h6>
      <?php foreach ($items as $item): ?>
        <div class="flex between small mb-2">
          <span><?= e($item['name']) ?> &times; <?= (int) $item['quantity'] ?></span>
          <span><?= e(money($item['subtotal'])) ?></span>
        </div>
      <?php endforeach; ?>
      <hr>
      <div class="flex between small mb-1"><span class="muted">Subtotal</span><span><?= e(money($o['subtotal'])) ?></span></div>
      <?php if ((float) $o['discount'] > 0): ?><div class="flex between small mb-1"><span class="muted">Promo discount (<?= e($o['promo_code']) ?>)</span><span class="text-success">- <?= e(money($o['discount'])) ?></span></div><?php endif; ?>
      <div class="flex between small mb-1"><span class="muted">Tax</span><span><?= e(money($o['tax'])) ?></span></div>
      <div class="flex between bold mt-2"><span>Total</span><span><?= e(money($o['total_amount'])) ?></span></div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="ps-card p-4">
      <div class="small mb-2"><span class="muted">For:</span> <?= e(CustomerOrder::whoFor($o)) ?></div>
      <?php if (pickup_label($o) !== null): ?><div class="small mb-2"><strong>Scheduled pickup:</strong> <?= e(pickup_label($o)) ?></div><?php endif; ?>
      <?php if ($o['delivery_method'] === Status::METHOD_DELIVERY): ?>
        <div class="small mb-2"><span class="muted">Home delivery to:</span><br><?= e($o['delivery_address'] ?? '') ?></div>
      <?php else: ?>
        <div class="small mb-2"><span class="muted">Store pickup at:</span><br><?= e(STORE_ADDRESS) ?></div>
      <?php endif; ?>
      <div class="small mb-1"><span class="muted">Payment:</span> <?= e(CustomerOrder::paymentMethodLabel($o)) ?></div>
      <div class="small mb-3"><span class="muted">Payment status:</span> <?= e(CustomerOrder::paymentLabel($o['payment_status'], $o['payment_method'])) ?><?= !empty($o['transaction_reference']) ? ' (ref. ' . e($o['transaction_reference']) . ')' : '' ?></div>
      <?php if (CustomerOrder::canPayOnline($o)): ?>
        <a href="<?= e(url('/customer/payhere/pay/' . (int) $o['order_id'])) ?>" class="btn btn-ps-primary w-100 mb-2">Pay now</a>
      <?php endif; ?>
      <a href="<?= e(url('/customer/orders/' . (int) $o['order_id'])) ?>" class="btn btn-ps-primary w-100">View order</a>
    </div>
  </div>
</div>
