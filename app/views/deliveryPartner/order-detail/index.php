<?php
/**
 * Delivery details (only MY delivery reaches this page) and its actions.
 * Variables: $d (delivery + order + customer + payment), $lines (medicine,
 * quantity), $issues, $isCod (payment method is Cash).
 *
 * Which action shows depends on the delivery status:
 *   Assigned   -> Accept
 *   Accepted   -> Start delivery (In transit)
 *   In_transit -> Confirm completion (receiver name, COD)
 *   Assigned / Accepted / In_transit -> Report issue
 */
$id        = (int) $d['delivery_id'];
$status    = $d['status'];
$isActive  = in_array($status, DeliveryPartnerDelivery::ACTIVE_STATUSES, true);
$codToTake = $isCod && $d['payment_status'] === Status::PAYMENT_PENDING;
?>
<a class="back-link" href="<?= e(url('/deliveryPartner/deliveries')) ?>">
  <svg viewBox="0 0 24 24"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
  Back to Deliveries
</a>

<div class="page-header-row">
  <div>
    <h2 class="page-heading">Order <?= e($d['order_reference']) ?></h2>
    <p class="page-subheading"><?= e($d['customer_name']) ?></p>
  </div>
  <span class="status-badge <?= e(DeliveryPartnerDelivery::BADGE[$status]) ?>"><?= e(str_replace('_', ' ', $status)) ?></span>
</div>

<div class="lower-grid detail-grid">
  <div class="card">
    <div class="detail-section">
      <h3>Delivery details</h3>
      <div class="detail-row"><span class="k">Customer</span><span class="v"><?= e($d['customer_name']) ?></span></div>
      <div class="detail-row"><span class="k">Contact number</span><span class="v"><a class="order-id-link" href="tel:<?= e($d['contact_number']) ?>"><?= e($d['contact_number']) ?></a></span></div>
      <div class="detail-row"><span class="k">Address</span><span class="v"><?= e($d['delivery_address'] ?? 'No address recorded') ?></span></div>
      <div class="detail-row"><span class="k">Order status</span><span class="v"><?= e(str_replace('_', ' ', $d['order_status'])) ?></span></div>
      <div class="detail-row"><span class="k">Assigned</span><span class="v"><?= e(dt($d['assigned_at'])) ?></span></div>
      <?php if ($d['delivered_at'] !== null): ?>
        <div class="detail-row"><span class="k">Delivered</span><span class="v"><?= e(dt($d['delivered_at'])) ?></span></div>
      <?php endif; ?>
    </div>

    <div class="detail-section">
      <h3>Medicines in the parcel</h3>
      <?php foreach ($lines as $line): ?>
        <div class="detail-row"><span class="k"><?= e($line['medicine_name']) ?></span><span class="v">x <?= (int) $line['quantity'] ?></span></div>
      <?php endforeach; ?>
    </div>

    <div class="detail-section">
      <h3>Payment</h3>
      <?php if ($isCod): ?>
        <div class="detail-row"><span class="k">Method</span><span class="v">Cash on delivery</span></div>
        <?php if ($codToTake): ?>
          <div class="detail-row"><span class="k">Amount to collect</span><span class="v amount"><?= e(money($d['total_amount'])) ?></span></div>
        <?php else: ?>
          <div class="detail-row"><span class="k">Collected</span><span class="v"><?= e(money($d['payment_record_amount'])) ?>, <?= e(dt($d['collected_at'])) ?></span></div>
        <?php endif; ?>
      <?php elseif ($d['payment_method'] !== null): ?>
        <div class="detail-row"><span class="k">Method</span><span class="v"><?= e(str_replace('_', ' ', $d['payment_method'])) ?> (paid online)</span></div>
        <div class="detail-row"><span class="k">Amount to collect</span><span class="v">Nothing to collect</span></div>
      <?php else: ?>
        <div class="detail-row"><span class="k">Method</span><span class="v">No payment recorded - ask the pharmacy</span></div>
      <?php endif; ?>
    </div>

    <?php if ($d['notes'] !== null && $d['notes'] !== ''): ?>
      <div class="detail-section">
        <h3>Notes</h3>
        <p class="note-text"><?= nl2br(e($d['notes'])) ?></p>
      </div>
    <?php endif; ?>

    <?php if (!empty($issues)): ?>
      <div class="detail-section">
        <h3>Reported issues</h3>
        <?php foreach ($issues as $issue): ?>
          <div class="issue-row">
            <strong><?= e(str_replace('_', ' ', $issue['issue_type'])) ?></strong>
            <span class="muted"> - <?= e($issue['reported_by_name']) ?>, <?= e(dt($issue['reported_at'])) ?></span>
            <p><?= e($issue['description'] ?? '') ?></p>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-header action-head"><span class="card-title">Actions</span></div>

    <?php if ($status === Status::DELIVERY_ASSIGNED): ?>
      <form class="action-list" method="post" action="<?= e(url('/deliveryPartner/deliveries/' . $id . '/accept')) ?>">
        <?= csrf_field() ?>
        <p class="muted">The Admin assigned this delivery to you.</p>
        <button type="submit" class="btn-primary">Accept delivery</button>
      </form>
    <?php endif; ?>

    <?php if ($status === Status::DELIVERY_ACCEPTED): ?>
      <form class="action-list" method="post" action="<?= e(url('/deliveryPartner/deliveries/' . $id . '/status')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="status" value="<?= e(Status::DELIVERY_IN_TRANSIT) ?>">
        <p class="muted">Press this when you leave the pharmacy with the parcel. The customer is told it is on the way.</p>
        <button type="submit" class="btn-primary">Start delivery (In transit)</button>
      </form>
    <?php endif; ?>

    <?php if ($status === Status::DELIVERY_IN_TRANSIT): ?>
      <form class="action-list" method="post" action="<?= e(url('/deliveryPartner/deliveries/' . $id . '/complete')) ?>">
        <?= csrf_field() ?>
        <h4>Confirm completion</h4>
        <div class="form-group">
          <label for="receiver_name">Received by (required)</label>
          <input type="text" id="receiver_name" name="receiver_name" maxlength="<?= (int) DeliveryPartnerDelivery::RECEIVER_MAX ?>" required>
        </div>
        <div class="form-group">
          <label for="note">Note (optional)</label>
          <textarea id="note" name="note" maxlength="<?= (int) DeliveryPartnerDelivery::NOTES_MAX ?>"></textarea>
        </div>
        <?php if ($codToTake): ?>
          <label class="check-row">
            <input type="checkbox" name="cod_collected" value="1">
            COD collected
          </label>
          <div class="form-group">
            <label for="cod_amount">Amount collected</label>
            <input type="number" id="cod_amount" name="cod_amount" min="0" step="0.01" value="<?= e(number_format((float) $d['total_amount'], 2, '.', '')) ?>">
          </div>
          <div class="form-group">
            <label for="discrepancy_note">Discrepancy note (required if the amount is different)</label>
            <textarea id="discrepancy_note" name="discrepancy_note" maxlength="<?= (int) DeliveryPartnerDelivery::NOTES_MAX ?>"></textarea>
          </div>
        <?php endif; ?>
        <button type="submit" class="btn-primary">Mark as Delivered</button>
      </form>
    <?php endif; ?>

    <?php if ($isActive): ?>
      <form class="action-list with-border" method="post" action="<?= e(url('/deliveryPartner/deliveries/' . $id . '/issue')) ?>">
        <?= csrf_field() ?>
        <h4>Report a delivery issue</h4>
        <div class="form-group">
          <label for="issue_type">Type</label>
          <select id="issue_type" name="issue_type" required>
            <option value="">Choose...</option>
            <?php foreach (Status::ISSUE_TYPES as $type): ?>
              <option value="<?= e($type) ?>"><?= e(str_replace('_', ' ', $type)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="description">What happened (required)</label>
          <textarea id="description" name="description" maxlength="<?= (int) DeliveryPartnerDelivery::NOTES_MAX ?>" required></textarea>
        </div>
        <p class="muted">The delivery becomes Failed. The pharmacy and the Admin are notified, and the Admin re-assigns it.</p>
        <button type="submit" class="btn-outline danger">Report issue</button>
      </form>
    <?php else: ?>
      <p class="action-list muted">This delivery is finished. Nothing more to do.</p>
    <?php endif; ?>
  </div>
</div>
