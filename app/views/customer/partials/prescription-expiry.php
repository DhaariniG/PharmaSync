<?php if (!empty($expiringPrescriptions)): ?>
<div class="note note-warn mb-3" role="status">
  <strong><?= icon('triangle-alert', 'me-1') ?>Prescriptions expiring within 72 hours</strong>
  <?php foreach ($expiringPrescriptions as $rx): ?>
    <div class="small mt-1"><a href="<?= e(url('/customer/prescription/status/' . (int) $rx['prescription_id'])) ?>">Prescription #<?= (int) $rx['prescription_id'] ?></a> (<?= e(CustomerPrescription::whoFor($rx)) ?>) — expires <?= e(dt($rx['valid_until'])) ?>.</div>
  <?php endforeach; ?>
  <p class="small mb-0 mt-2">If you need further treatment, consult your doctor about a renewed prescription.</p>
</div>
<?php endif; ?>
