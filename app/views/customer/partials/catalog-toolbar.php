<?php
/*
 * Above the medicine grid: how many results, one chip per active filter
 * (each with an x to remove just that one), and the sort dropdown.
 * Include partials/catalog-url.php first.
 *
 * Expects: $total, $filters, $filterUrl, $hasFilters, $formAction, $categories.
 */
$typeLabels = ['otc' => 'Over the counter', 'rx' => 'Prescription'];
?>
<div class="flex between middle mb-3 wrap gap-2">
  <div class="flex wrap middle gap-2">
    <span class="muted small"><?= (int) $total ?> <?= (int) $total === 1 ? 'medicine' : 'medicines' ?></span>

    <?php if ($filters['category'] !== null && isset($categories[$filters['category']])): ?>
      <span class="ps-chip"><?= e($categories[$filters['category']]) ?>
        <a href="<?= e($filterUrl(['category' => null])) ?>" aria-label="Remove category filter"><?= icon('x') ?></a>
      </span>
    <?php endif; ?>

    <?php if ($filters['type'] !== ''): ?>
      <span class="ps-chip"><?= e($typeLabels[$filters['type']]) ?>
        <a href="<?= e($filterUrl(['type' => ''])) ?>" aria-label="Remove type filter"><?= icon('x') ?></a>
      </span>
    <?php endif; ?>

    <?php if ($filters['in_stock']): ?>
      <span class="ps-chip">In stock only
        <a href="<?= e($filterUrl(['in_stock' => false])) ?>" aria-label="Remove in-stock filter"><?= icon('x') ?></a>
      </span>
    <?php endif; ?>

    <?php if ($hasFilters): ?>
      <a href="<?= e($filterUrl(['category' => null, 'type' => '', 'in_stock' => false])) ?>" class="small">Clear all</a>
    <?php endif; ?>
  </div>

  <form method="GET" action="<?= e($formAction) ?>" class="flex middle gap-2">
    <?php // Every other filter rides along, so changing the sort keeps them. ?>
    <?php if ($filters['q'] !== ''): ?>
      <input type="hidden" name="q" value="<?= e($filters['q']) ?>">
    <?php endif; ?>
    <?php if ($filters['category'] !== null): ?>
      <input type="hidden" name="category" value="<?= (int) $filters['category'] ?>">
    <?php endif; ?>
    <?php if ($filters['type'] !== ''): ?>
      <input type="hidden" name="type" value="<?= e($filters['type']) ?>">
    <?php endif; ?>
    <?php if ($filters['in_stock']): ?>
      <input type="hidden" name="in_stock" value="1">
    <?php endif; ?>

    <label class="small muted mb-0" for="psSort">Sort by:</label>
    <select name="sort" id="psSort" class="field field-sm" style="width:auto;" onchange="this.form.submit()">
      <option value="name" <?= $filters['sort'] === 'name' ? 'selected' : '' ?>>Name (A-Z)</option>
      <option value="price_asc" <?= $filters['sort'] === 'price_asc' ? 'selected' : '' ?>>Price: Low to High</option>
      <option value="price_desc" <?= $filters['sort'] === 'price_desc' ? 'selected' : '' ?>>Price: High to Low</option>
    </select>
    <noscript><button type="submit" class="btn btn-ps-outline btn-sm">Sort</button></noscript>
  </form>
</div>
