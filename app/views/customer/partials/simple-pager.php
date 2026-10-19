<?php
/*
 * Page links for a plain list (My Orders, My Prescriptions).
 * Expects: $page, $pages, and $pageUrl - a function that turns a page
 * number into the full link (so it can keep a filter such as ?status=).
 */
?>
<?php if ($pages > 1): ?>
  <nav class="mt-3" aria-label="Pages">
    <ul class="pager pager-sm center">
      <li class="pager-item <?= $page <= 1 ? 'disabled' : '' ?>">
        <a class="pager-link" href="<?= e($pageUrl(max(1, $page - 1))) ?>" aria-label="Previous page">&laquo;</a>
      </li>
      <?php for ($p = 1; $p <= $pages; $p++): ?>
        <li class="pager-item <?= $p === $page ? 'active' : '' ?>">
          <a class="pager-link" href="<?= e($pageUrl($p)) ?>"><?= $p ?></a>
        </li>
      <?php endfor; ?>
      <li class="pager-item <?= $page >= $pages ? 'disabled' : '' ?>">
        <a class="pager-link" href="<?= e($pageUrl(min($pages, $page + 1))) ?>" aria-label="Next page">&raquo;</a>
      </li>
    </ul>
  </nav>
<?php endif; ?>
