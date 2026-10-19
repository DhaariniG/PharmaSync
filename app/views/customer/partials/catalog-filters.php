<?php
/*
 * Catalog filter sidebar - used by the catalog page and the search page.
 * Include partials/catalog-url.php first (it gives $filterUrl).
 *
 * Expects: $formAction, $filters, $filterUrl, $hasFilters, $categories,
 *          $categoryCounts.
 * Category links keep every other filter. The form keeps the search
 * text and the sort in hidden fields.
 */
?>
<div class="ps-filter-group">
  <div class="title">Categories</div>
  <a href="<?= e($filterUrl(['category' => null])) ?>" class="block nounderline mb-1 <?= $filters['category'] === null ? 'bold text-dark' : 'muted' ?>">
    All medicines <span class="muted">(<?= (int) array_sum($categoryCounts) ?>)</span>
  </a>
  <?php foreach ($categories as $id => $name): ?>
    <a href="<?= e($filterUrl(['category' => $id])) ?>" class="block nounderline mb-1 <?= $filters['category'] === $id ? 'bold text-dark' : 'muted' ?>">
      <?= e($name) ?> <span class="muted">(<?= (int) ($categoryCounts[$id] ?? 0) ?>)</span>
    </a>
  <?php endforeach; ?>
</div>

<form method="GET" action="<?= e($formAction) ?>">
  <?php // Keep what this form does not show: search text, category and sort. ?>
  <?php if ($filters['q'] !== ''): ?>
    <input type="hidden" name="q" value="<?= e($filters['q']) ?>">
  <?php endif; ?>
  <?php if ($filters['category'] !== null): ?>
    <input type="hidden" name="category" value="<?= (int) $filters['category'] ?>">
  <?php endif; ?>
  <?php if ($filters['sort'] !== 'name'): ?>
    <input type="hidden" name="sort" value="<?= e($filters['sort']) ?>">
  <?php endif; ?>

  <div class="ps-filter-group">
    <div class="title">Type</div>
    <div class="check-row">
      <input class="check-box" type="radio" name="type" value="" id="typeAll" <?= $filters['type'] === '' ? 'checked' : '' ?>>
      <label class="check-text small" for="typeAll">All</label>
    </div>
    <div class="check-row">
      <input class="check-box" type="radio" name="type" value="otc" id="typeOtc" <?= $filters['type'] === 'otc' ? 'checked' : '' ?>>
      <label class="check-text small" for="typeOtc">Over the counter (OTC)</label>
    </div>
    <div class="check-row">
      <input class="check-box" type="radio" name="type" value="rx" id="typeRx" <?= $filters['type'] === 'rx' ? 'checked' : '' ?>>
      <label class="check-text small" for="typeRx">Prescription (Rx)</label>
    </div>
  </div>

  <div class="ps-filter-group">
    <div class="title">Availability</div>
    <div class="check-row">
      <input class="check-box" type="checkbox" name="in_stock" value="1" id="inStock" <?= $filters['in_stock'] ? 'checked' : '' ?>>
      <label class="check-text small" for="inStock">In stock only</label>
    </div>
  </div>

  <button type="submit" class="btn btn-ps-primary btn-sm w-100 mt-3">Apply Filters</button>
  <?php if ($hasFilters): ?>
    <a href="<?= e($filterUrl(['category' => null, 'type' => '', 'in_stock' => false])) ?>" class="btn btn-ps-outline btn-sm w-100 mt-2">Clear Filters</a>
  <?php endif; ?>
</form>
