<nav aria-label="breadcrumb">
  <ol class="crumbs small">
    <li class="crumb"><a href="<?= e(url('/customer/catalog')) ?>">Medicines</a></li>
    <li class="crumb"><a href="<?= e(url('/customer/product/' . (int) $original['medicine_id'])) ?>"><?= e($original['name']) ?></a></li>
    <li class="crumb active">Alternates</li>
  </ol>
</nav>

<?php if ((int) $original['stock'] === 0): ?>
  <div class="note note-warn flex middle gap-2">
    <?= icon('triangle-alert') ?>
    <div><strong><?= e($original['name']) ?></strong> is out of stock right now.</div>
  </div>
<?php endif; ?>

<h5 class="ps-section-title mb-1">Alternates for <?= e($original['name']) ?></h5>
<?php if (!empty($original['generic_name'])): ?>
  <p class="muted mb-3">In-stock medicines with the same generic name: <strong><?= e($original['generic_name']) ?></strong>.</p>
<?php endif; ?>

<?php if (empty($alternates)): ?>
  <div class="ps-empty-state ps-card">
    <?= icon('package-open') ?>
    <h5 class="mt-3">No alternates in stock right now</h5>
    <p class="muted">No other medicine with the same generic name is in stock. You can ask to be notified on the product page.</p>
    <a href="<?= e(url('/customer/product/' . (int) $original['medicine_id'])) ?>" class="btn btn-ps-primary mt-2">Back to <?= e($original['name']) ?></a>
  </div>
<?php else: ?>
  <div class="row g-3">
    <?php foreach ($alternates as $m): ?>
      <div class="col-6 col-md-4 col-lg-3">
        <?php require __DIR__ . '/../partials/medicine-card.php'; ?>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
