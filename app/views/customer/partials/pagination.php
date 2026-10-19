<?php
/*
 * Page links under the catalog / search grid. Include catalog-url.php first.
 * Expects: $filters (with 'page'), $pages, $filterUrl.
 * Every link is built with $filterUrl, so the filters stay on.
 */
$current = (int) $filters['page'];
?>
<?php if ($pages > 1): ?>
  <nav class="mt-4" aria-label="Pages">
    <ul class="pager pager-sm center">
      <li class="pager-item <?= $current <= 1 ? 'disabled' : '' ?>">
        <a class="pager-link" href="<?= e($filterUrl(['page' => max(1, $current - 1)])) ?>" aria-label="Previous page">&laquo;</a>
      </li>
      <?php for ($p = 1; $p <= $pages; $p++): ?>
        <li class="pager-item <?= $p === $current ? 'active' : '' ?>">
          <a class="pager-link" href="<?= e($filterUrl(['page' => $p])) ?>"><?= $p ?></a>
        </li>
      <?php endfor; ?>
      <li class="pager-item <?= $current >= $pages ? 'disabled' : '' ?>">
        <a class="pager-link" href="<?= e($filterUrl(['page' => min($pages, $current + 1)])) ?>" aria-label="Next page">&raquo;</a>
      </li>
    </ul>
  </nav>
<?php endif; ?>
