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
      <?php if ((float) $o['discount'] > 0): ?><div class="flex between small mb-1"><span class="muted">Promo discount (<?= e($o['promo_code']) ?>)</span><span class="text-success">- <?= e(money($o['discount'])) ?></span></div><?php endif; ?>
      <div class="flex between small mb-1"><span class="muted">Tax</span><span><?= e(money($o['tax'])) ?></span></div>
      <div class="flex between bold mt-2"><span>Total</span><span><?= e(money($o['total_amount'])) ?></span></div>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="ps-card p-4 mb-3">
      <h6 class="bold mb-3">Delivery</h6>
      <?php if (pickup_label($o) !== null): ?><div class="small mb-2"><strong>Scheduled pickup:</strong> <?= e(pickup_label($o)) ?></div><?php endif; ?>
      <?php if ($o['delivery_method'] === Status::METHOD_DELIVERY): ?>
        <div class="small mb-2"><span class="muted">Home delivery to</span><br><?= e($o['delivery_address'] ?? '—') ?></div>
        <div class="small mb-1"><span class="muted">Delivery status:</span> <?= e($o['partner_delivery_status'] ?? 'Not sent yet') ?></div>
        <div class="small"><span class="muted">Delivery partner:</span> <?= e($o['partner_name'] ?? 'Not assigned yet') ?></div>

      <?php else: ?>
        <div class="small"><span class="muted">Store pickup at</span><br><?= e(STORE_NAME) ?>, <?= e(STORE_ADDRESS) ?></div>
      <?php endif; ?>
    </div>

    <?php if (PickupBooking::canReschedule($o)): ?>
      <div class="ps-card p-4 mb-3">
        <h6 class="bold mb-2">Reschedule pickup</h6>
        <form method="POST" action="<?= e(url('/customer/orders/reschedule/' . (int) $o['order_id'])) ?>">
          <?= csrf_field() ?>
          <label class="field-label small" for="newPickupSlot">New collection date and time</label>
          <select class="field" id="newPickupSlot" name="pickup_slot" required>
            <option value="">Choose another slot</option>
            <?php foreach ($rescheduleSlots as $slot): ?>
              <?php if ($slot['value'] === ($o['pickup_date'] . ' ' . substr((string) $o['pickup_time'], 0, 5))) continue; ?>
              <option value="<?= e($slot['value']) ?>"><?= e($slot['label']) ?></option>
            <?php endforeach; ?>
          </select>
          <p class="small muted mt-2">At least two hours ahead, within the next seven days. The pharmacy will be notified.</p>
          <button class="btn btn-ps-outline w-100" type="submit">Reschedule pickup</button>
        </form>
      </div>
    <?php endif; ?>
    <?php if ($o['delivery_method'] === Status::METHOD_PICKUP && $o['status'] === Status::ORDER_READY_FOR_PICKUP): ?>
      <div class="ps-card p-4 mb-3">
        <h6 class="bold mb-2">Collection verification</h6>
        <?php if ($collectionCode !== null): ?>
          <div class="note note-plain text-center"><strong style="font-size:1.7rem;letter-spacing:.25em;"> <?= e($collectionCode) ?> </strong></div>
          <p class="small muted">Valid until <?= e(dt($o['pickup_code_expires_at'])) ?>. Show this code and a valid photo ID to the pharmacist. Keep it private until collection.</p>
          <?php if (!empty($o['pickup_code_locked_until']) && strtotime($o['pickup_code_locked_until']) > time()): ?>
            <p class="note note-warn small">Verification locked until <?= e(dt($o['pickup_code_locked_until'])) ?> after incorrect attempts.</p>
          <?php endif; ?>
        <?php else: ?>
          <p class="small muted">Generate a collection code if your order predates this feature or the previous code has expired.</p>
          <form method="POST" action="<?= e(url('/customer/orders/pickup-code/' . (int) $o['order_id'])) ?>">
            <?= csrf_field() ?><button class="btn btn-ps-primary w-100" type="submit">Generate collection code</button>
          </form>
        <?php endif; ?>
      </div>
    <?php elseif (!empty($o['pickup_verified_at'])): ?>
      <div class="note note-plain small mb-3">Collection verified <?= e(dt($o['pickup_verified_at'])) ?>.</div>
    <?php endif; ?>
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
      <?php foreach ($refunds as $refund): ?>
        <div class="small mb-1"><span class="muted">Refund <?= e(money($refund['amount'])) ?>:</span>
          <?= $refund['status'] === Status::PAYMENT_ISSUE_RESOLVED ? 'returned on ' . e(dt($refund['resolved_at'])) : 'being processed by the pharmacy' ?></div>
      <?php endforeach; ?>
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
