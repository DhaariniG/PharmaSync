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
      <div class="flex between small mb-1"><span class="muted">Tax</span><span><?= e(money($o['tax'])) ?></span></div>
      <div class="flex between bold mt-2"><span>Total to pay in cash</span><span><?= e(money($o['total_amount'])) ?></span></div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="ps-card p-4">
      <div class="small mb-2"><span class="muted">For:</span> <?= e(CustomerOrder::whoFor($o)) ?></div>
      <?php if ($o['delivery_method'] === Status::METHOD_DELIVERY): ?>
        <div class="small mb-2"><span class="muted">Home delivery to:</span><br><?= e($o['delivery_address'] ?? '') ?></div>
        <div class="small mb-3"><span class="muted">Payment:</span> cash on delivery</div>
      <?php else: ?>
        <div class="small mb-2"><span class="muted">Store pickup at:</span><br><?= e(STORE_ADDRESS) ?></div>
        <div class="small mb-3"><span class="muted">Payment:</span> cash at pickup</div>
      <?php endif; ?>
      <a href="<?= e(url('/customer/orders/' . (int) $o['order_id'])) ?>" class="btn btn-ps-primary w-100">View order</a>
    </div>
  </div>
</div>
