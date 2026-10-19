<?php
  // One URL for this page. Filter links, forms and page links start from it.
  $formAction = url('/customer/catalog');
  require __DIR__ . '/../partials/catalog-url.php';
?>
<div class="flex between top mb-4 wrap gap-2">
  <div>
    <h3 class="bold mb-1">Pharmacy Catalog</h3>
    <p class="muted mb-0">Browse our medicines. Stock is live; Rx medicines need an approved prescription at checkout.</p>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-3">
    <div class="ps-card p-3">
      <?php require __DIR__ . '/../partials/catalog-filters.php'; ?>
    </div>
  </div>

  <div class="col-lg-9">
    <?php require __DIR__ . '/../partials/catalog-toolbar.php'; ?>

    <?php if (empty($items)): ?>
      <div class="ps-empty-state ps-card">
        <?= icon('search') ?>
        <h5 class="mt-3">No medicines found</h5>
        <p class="muted">No medicine matches these filters. Try removing one.</p>
        <a href="<?= e(url('/customer/catalog')) ?>" class="btn btn-ps-primary mt-2">Show all medicines</a>
      </div>
    <?php else: ?>
      <div class="row g-3">
        <?php foreach ($items as $m): ?>
          <div class="col-6 col-lg-4">
            <?php require __DIR__ . '/../partials/medicine-card.php'; ?>
          </div>
        <?php endforeach; ?>
      </div>

      <?php require __DIR__ . '/../partials/pagination.php'; ?>
    <?php endif; ?>
  </div>
</div>
