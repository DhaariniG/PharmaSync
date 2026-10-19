<?php
/*
 * Order detail. Expects: $order (CustomerOrder::find), $items, $progress.
 */
$o = $order;
?>
<nav aria-label="breadcrumb">
  <ol class="crumbs small">
    <li class="crumb"><a href="<?= e(url('/customer/orders')) ?>">My Orders</a></li>
    <li class="crumb active"><?= e($o['order_reference']) ?></li>
  </ol>
</nav>

<div class="flex between middle mb-3 wrap gap-2">
  <div>
    <h4 class="bold mb-1">Order <?= e($o['order_reference']) ?></h4>
    <p class="muted mb-0">Placed <?= e(dt($o['created_at'])) ?> &middot; for <?= e(CustomerOrder::whoFor($o)) ?></p>
  </div>
  <span class="ps-status ps-status-<?= e(CustomerOrder::tone($o['status'])) ?> size-6"><?= e(CustomerOrder::label($o['status'])) ?></span>
</div>

<?php require __DIR__ . '/../partials/order-progress.php'; ?>

<?php if ($o['status'] === Status::ORDER_REJECTED): ?>
  <div class="note note-danger">The pharmacist rejected this order.<?= !empty($o['notes']) ? ' Note: ' . e($o['notes']) : '' ?> <?= $o['payment_status'] === Status::PAYMENT_REFUNDED ? 'Your online payment will be refunded (handled manually by the pharmacy).' : 'Nothing will be charged.' ?></div>
<?php elseif ($o['status'] === Status::ORDER_CANCELLED): ?>
  <div class="note note-plain">This order was cancelled. <?= $o['payment_status'] === Status::PAYMENT_REFUNDED ? 'Your online payment will be refunded (handled manually by the pharmacy).' : 'Nothing will be charged.' ?></div>
<?php endif; ?>

<div class="row g-4">
  <div class="col-lg-8">
    <div class="ps-card p-4 mb-3">
      <h6 class="bold mb-3">Items</h6>
      <div class="table-wrap">
        <table class="table mb-0">
          <thead><tr><th>Medicine</th><th>Price</th><th>Qty</th><th class="text-end">Total</th></tr></thead>
          <tbody>
            <?php foreach ($items as $item): ?>
              <tr>
                <td><?= e($item['name']) ?><?php if ((int) $item['requires_prescription'] === 1): ?> <span class="tag ps-badge-rx">Rx</span><?php endif; ?></td>
                <td><?= e(money($item['unit_price'])) ?></td>
                <td><?= (int) $item['quantity'] ?></td>
                <td class="text-end"><?= e(money($item['subtotal'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <hr>
      <div class="flex between small mb-1"><span class="muted">Subtotal</span><span><?= e(money($o['subtotal'])) ?></span></div>
      <div class="flex between small mb-1"><span class="muted">Delivery fee</span><span><?= e(money($o['delivery_fee'])) ?></span></div>
      <div class="flex between small mb-1"><span class="muted">Tax</span><span><?= e(money($o['tax'])) ?></span></div>
      <div class="flex between bold mt-2"><span>Total</span><span><?= e(money($o['total_amount'])) ?></span></div>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="ps-card p-4 mb-3">
      <h6 class="bold mb-3">Delivery</h6>
      <?php if ($o['delivery_method'] === Status::METHOD_DELIVERY): ?>
        <div class="small mb-2"><span class="muted">Home delivery to</span><br><?= e($o['delivery_address'] ?? '—') ?></div>
        <div class="small mb-1"><span class="muted">Delivery status:</span> <?= e($o['delivery_status'] ?? 'Not sent yet') ?></div>
        <div class="small"><span class="muted">Delivery partner:</span> <?= e($o['partner_name'] ?? 'Not assigned yet') ?></div>
      <?php else: ?>
        <div class="small"><span class="muted">Store pickup at</span><br><?= e(STORE_NAME) ?>, <?= e(STORE_ADDRESS) ?></div>
      <?php endif; ?>
    </div>

    <div class="ps-card p-4 mb-3">
      <h6 class="bold mb-3">Payment</h6>
      <div class="small mb-1"><span class="muted">Method:</span> <?= e(CustomerOrder::paymentMethodLabel($o)) ?></div>
      <div class="small mb-1"><span class="muted">Status:</span> <?= e(CustomerOrder::paymentLabel($o['payment_status'], $o['payment_method'])) ?></div>
      <?php if (!empty($o['transaction_reference'])): ?>
        <div class="small mb-1"><span class="muted">PayHere reference:</span> <?= e($o['transaction_reference']) ?></div>
      <?php endif; ?>
      <?php if ($o['payment_status'] === Status::PAYMENT_SUCCESSFUL && $o['paid_at'] !== null): ?>
        <div class="small mb-1"><span class="muted">Paid:</span> <?= e(dt($o['paid_at'])) ?></div>
      <?php endif; ?>
      <?php if (!empty($o['payment_notes'])): ?>
        <div class="small muted"><?= e($o['payment_notes']) ?></div>
      <?php endif; ?>
      <?php if (CustomerOrder::canPayOnline($o)): ?>
        <a href="<?= e(url('/customer/payhere/pay/' . (int) $o['order_id'])) ?>" class="btn btn-ps-primary w-100 mt-3">Pay now</a>
      <?php endif; ?>
    </div>

    <?php if ($o['prescription_id'] !== null): ?>
      <div class="ps-card p-4 mb-3">
        <h6 class="bold mb-3">Prescription used</h6>
        <a href="<?= e(url('/customer/prescription/status/' . (int) $o['prescription_id'])) ?>">Prescription #<?= (int) $o['prescription_id'] ?></a>
        <span class="muted small">(<?= e(CustomerPrescription::label((string) $o['prescription_status'])) ?>)</span>
      </div>
    <?php endif; ?>

    <div class="ps-card p-4">
      <h6 class="bold mb-3">Actions</h6>
      <div class="flex flex-col gap-2">
        <?php if (CustomerOrder::canConfirmReceipt($o)): ?>
          <form method="POST" action="<?= e(url('/customer/orders/confirm-receipt/' . (int) $o['order_id'])) ?>">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-ps-primary w-100">Confirm I received it</button>
          </form>
        <?php endif; ?>

        <?php if (CustomerOrder::hasReceipt($o)): ?>
          <a href="<?= e(url('/customer/orders/receipt/' . (int) $o['order_id'])) ?>" class="btn btn-ps-outline w-100" target="_blank" rel="noopener"><?= icon('download', 'me-1') ?>Receipt</a>
        <?php endif; ?>

        <form method="POST" action="<?= e(url('/customer/orders/reorder/' . (int) $o['order_id'])) ?>">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-ps-outline w-100"><?= icon('rotate-cw', 'me-1') ?>Order again</button>
        </form>

        <?php if (CustomerOrder::canCancel($o)): ?>
          <form method="POST" action="<?= e(url('/customer/orders/cancel/' . (int) $o['order_id'])) ?>" onsubmit="return confirm('Cancel order <?= e($o['order_reference']) ?>?');">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-text text-danger w-100">Cancel order</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
