<?php
/*
 * One prescription. Expects: $prescription (CustomerPrescription::find),
 * $items (CustomerPrescription::items: what the pharmacist read off it,
 * with price and sellable stock), $orders (orders that used it).
 */
$p      = $prescription;
$isPdf  = strtolower(pathinfo((string) $p['image_path'], PATHINFO_EXTENSION)) === 'pdf';
$fileUrl = url('/customer/prescription/file/' . (int) $p['prescription_id']);
?>
<nav aria-label="breadcrumb">
  <ol class="crumbs small">
    <li class="crumb"><a href="<?= e(url('/customer/prescriptions')) ?>">My Prescriptions</a></li>
    <li class="crumb active">#<?= (int) $p['prescription_id'] ?></li>
  </ol>
</nav>

<div class="flex between middle mb-3 wrap gap-2">
  <h4 class="bold mb-0">Prescription #<?= (int) $p['prescription_id'] ?></h4>
  <span class="ps-status ps-status-<?= e(CustomerPrescription::tone($p['status'])) ?> size-6"><?= e(CustomerPrescription::label($p['status'])) ?></span>
</div>

<?php if ($p['status'] === Status::RX_REJECTED): ?>
  <div class="note note-danger"><strong>Rejected.</strong> <?= e($p['pharmacist_notes'] ?? 'No reason was given.') ?></div>
<?php elseif ($p['status'] === Status::RX_APPROVED): ?>
  <?php if (CustomerPrescription::isExpired($p)): ?>
    <div class="note note-warn">This approval expired on <?= e(dt($p['valid_until'])) ?>. Please upload the prescription again.</div>
  <?php else: ?>
    <div class="note note-success">Approved. You can use it at checkout until <strong><?= e(dt($p['valid_until'])) ?></strong>.</div>
  <?php endif; ?>
<?php elseif ($p['status'] === Status::RX_PENDING): ?>
  <div class="note note-plain">Waiting for a pharmacist to review it.</div>
<?php endif; ?>

<div class="row g-4">
  <div class="col-lg-5">
    <div class="ps-card p-3">
      <?php if ($isPdf): ?>
        <div class="ps-empty-state">
          <?= icon('scroll-text') ?>
          <p class="muted mt-2">This prescription is a PDF.</p>
        </div>
      <?php else: ?>
        <img src="<?= e($fileUrl) ?>" class="w-100 rounded" alt="Prescription #<?= (int) $p['prescription_id'] ?>">
      <?php endif; ?>
      <a href="<?= e($fileUrl) ?>" target="_blank" rel="noopener" class="btn btn-ps-outline btn-sm w-100 mt-2"><?= icon('eye', 'me-1') ?>Open the file</a>
    </div>
  </div>

  <div class="col-lg-7">
    <div class="ps-card p-4 mb-3">
      <h6 class="bold mb-3">Details</h6>
      <div class="flex between small mb-2"><span class="muted">For</span><span><?= e(CustomerPrescription::whoFor($p)) ?></span></div>
      <div class="flex between small mb-2"><span class="muted">Uploaded</span><span><?= e(dt($p['uploaded_at'])) ?></span></div>
      <?php if ($p['reviewed_at'] !== null): ?>
        <div class="flex between small mb-2"><span class="muted">Reviewed</span><span><?= e(dt($p['reviewed_at'])) ?></span></div>
      <?php endif; ?>
      <?php if ($p['valid_until'] !== null): ?>
        <div class="flex between small mb-2"><span class="muted">Valid until</span><span><?= e(dt($p['valid_until'])) ?></span></div>
      <?php endif; ?>
      <?php if (!empty($p['customer_notes'])): ?>
        <div class="small mt-3"><span class="muted">Your note:</span> <?= e($p['customer_notes']) ?></div>
      <?php endif; ?>
      <?php if (!empty($p['pharmacist_notes']) && $p['status'] !== Status::RX_REJECTED): ?>
        <div class="small mt-2"><span class="muted">Pharmacist's note:</span> <?= e($p['pharmacist_notes']) ?></div>
      <?php endif; ?>
    </div>

    <div class="ps-card p-4 mb-3">
      <h6 class="bold mb-3">Medicines on this prescription</h6>
      <?php if (empty($items)): ?>
        <p class="muted small mb-0">The pharmacist lists the medicines when reviewing it.</p>
      <?php else: ?>
        <div class="table-wrap">
          <table class="table mb-0">
            <thead><tr><th>Medicine</th><th>Quantity</th><th>Dosage</th><th>Price</th><th>Availability</th><th>Status</th></tr></thead>
            <tbody>
              <?php foreach ($items as $item): ?>
                <tr>
                  <td>
                    <?= e($item['name']) ?>
                    <?php if ($item['substitute_name'] !== null): ?><span class="block muted small">Pharmacist's substitute: <?= e($item['substitute_name']) ?></span><?php endif; ?>
                    <?php if ($item['fulfillment_status'] === Status::RX_ITEM_AWAITING_RESTOCK): ?>
                      <span class="block muted small">Waiting for stock. Use Notify me when available on <a href="<?= e(url('/customer/product/' . (int) $item['medicine_id'])) ?>">the medicine page</a>.</span>
                    <?php endif; ?>
                  </td>
                  <td><?= (int) $item['prescribed_quantity'] ?></td>
                  <td><?= e($item['prescribed_dosage'] ?? '—') ?></td>
                  <td class="small"><?= e(money($item['unit_price'])) ?></td>
                  <td class="small"><?= e(CustomerPrescription::availability($item)) ?></td>
                  <td><?= status_badge($item['fulfillment_status']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>

      <?php if ($p['status'] === Status::RX_APPROVED && !CustomerPrescription::isExpired($p) && !empty($items)): ?>
        <form method="POST" action="<?= e(url('/customer/prescription/order/' . (int) $p['prescription_id'])) ?>" class="mt-3">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-ps-primary w-100"><?= icon('shopping-cart', 'me-1') ?>Order these medicines</button>
          <p class="muted small mt-2 mb-0">Adds the available medicines (and the pharmacist's substitutes) to your cart at the prescribed quantity. Medicines waiting for stock are skipped.</p>
        </form>
      <?php endif; ?>
    </div>

    <div class="ps-card p-4">
      <h6 class="bold mb-3">Orders that used it</h6>
      <?php if (empty($orders)): ?>
        <p class="muted small mb-0">Not used by any order yet.</p>
      <?php else: ?>
        <?php foreach ($orders as $o): ?>
          <div class="flex between middle small mb-2">
            <a href="<?= e(url('/customer/orders/' . (int) $o['order_id'])) ?>"><?= e($o['order_reference']) ?></a>
            <span class="ps-status ps-status-<?= e(CustomerOrder::tone($o['status'])) ?>"><?= e(CustomerOrder::label($o['status'])) ?></span>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>
