<?php
  // Search uses the same filters as the catalog; q rides along on every link.
  $formAction = url('/customer/search');
  require __DIR__ . '/../partials/catalog-url.php';
?>
<nav aria-label="breadcrumb">
  <ol class="crumbs small">
    <li class="crumb"><a href="<?= e(url('/customer/catalog')) ?>">Medicines</a></li>
    <li class="crumb active">Search Results</li>
  </ol>
</nav>

<div class="flex between middle mb-4 wrap gap-2">
  <h4 class="bold mb-0">Search results for '<?= e($filters['q']) ?>'</h4>
</div>

<div class="row g-4">
  <div class="col-lg-3">
    <div class="ps-card p-3">
      <?php require __DIR__ . '/../partials/catalog-filters.php'; ?>
    </div>
  </div>

  <div class="col-lg-9">
    <?php require __DIR__ . '/../partials/catalog-toolbar.php'; ?>

    <?php if (!empty($items)): ?>
      <div class="row g-3">
        <?php foreach ($items as $m): ?>
          <div class="col-6 col-lg-4">
            <?php require __DIR__ . '/../partials/medicine-card.php'; ?>
          </div>
        <?php endforeach; ?>
      </div>

      <?php require __DIR__ . '/../partials/pagination.php'; ?>
    <?php else: ?>
      <div class="ps-empty-state ps-card mb-4">
        <?= icon('search') ?>
        <h5 class="mt-3">No medicines found for '<?= e($filters['q']) ?>'</h5>
        <p class="muted">Check the spelling, search by the generic name, or remove a filter.</p>
        <a href="<?= e(url('/customer/catalog')) ?>" class="btn btn-ps-primary mt-2">Browse all medicines</a>
      </div>

      <?php if (!empty($suggested)): ?>
        <h6 class="bold mb-3">Popular medicines</h6>
        <div class="row g-3">
          <?php foreach ($suggested as $m): ?>
            <div class="col-6 col-lg-3">
              <?php require __DIR__ . '/../partials/medicine-card.php'; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
