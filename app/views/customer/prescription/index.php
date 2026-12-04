<?php
/*
 * My prescriptions. Expects: $prescriptions (one page), $page, $pages, $total.
 */
$pageUrl = fn(int $p) => url('/customer/prescriptions' . ($p > 1 ? '?page=' . $p : ''));
?>
<div class="flex between middle mb-4 wrap gap-2">
  <div>
    <h4 class="bold mb-1">My Prescriptions</h4>
    <p class="muted mb-0"><?= (int) $total ?> prescription<?= (int) $total === 1 ? '' : 's' ?> uploaded.</p>
  </div>
  <a href="<?= e(url('/customer/prescription/upload')) ?>" class="btn btn-ps-primary"><?= icon('upload', 'me-1') ?>Upload a prescription</a>
</div>

<?php require __DIR__ . '/../partials/prescription-expiry.php'; ?>
<?php if (empty($prescriptions)): ?>
  <div class="ps-empty-state ps-card">
    <?= icon('scroll-text') ?>
    <h5 class="mt-3">No prescriptions yet</h5>
    <p class="muted">Upload a photo or PDF of your prescription. A pharmacist reviews it before you order.</p>
    <a href="<?= e(url('/customer/prescription/upload')) ?>" class="btn btn-ps-primary mt-2">Upload a prescription</a>
  </div>
<?php else: ?>
  <div class="ps-card">
    <div class="table-wrap">
      <table class="table mb-0">
        <thead>
          <tr><th>Prescription</th><th>Uploaded</th><th>For</th><th>Status</th><th>Pharmacist's note</th><th>Valid until</th></tr>
        </thead>
        <tbody>
          <?php foreach ($prescriptions as $p): ?>
            <tr>
              <td class="semibold"><a href="<?= e(url('/customer/prescription/status/' . (int) $p['prescription_id'])) ?>">#<?= (int) $p['prescription_id'] ?></a></td>
              <td><?= e(dt($p['uploaded_at'], 'M j, Y')) ?></td>
              <td><?= e(CustomerPrescription::whoFor($p)) ?></td>
              <td><span class="ps-status ps-status-<?= e(CustomerPrescription::tone($p['status'])) ?>"><?= e(CustomerPrescription::label($p['status'])) ?></span></td>
              <td class="small"><?= e($p['pharmacist_notes'] ?? '—') ?></td>
              <td class="small">
                <?php if ($p['status'] === Status::RX_APPROVED && $p['valid_until'] !== null): ?>
                  <?= e(dt($p['valid_until'])) ?>
                  <?php if (CustomerPrescription::isExpired($p)): ?><span class="tag bg-secondary">Expired</span><?php endif; ?>
                <?php else: ?>
                  —
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php require __DIR__ . '/../partials/simple-pager.php'; ?>
<?php endif; ?>
