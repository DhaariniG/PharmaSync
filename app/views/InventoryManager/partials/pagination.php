<?php
/**
 * Page links for every Inventory Manager list. Keeps the current filters in
 * each link, so going to page 2 does not lose the search.
 *
 * Variables it expects:
 *   $page     - current page number
 *   $pages    - number of pages
 *   $total    - number of rows across all pages
 *   $shown    - number of rows on this page
 *   $per_page - rows per page
 *   $label    - what the rows are, e.g. 'batches'
 *   $baseUrl  - the list URL without a query string
 *   $filters  - the current filters (name => value)
 */
$from = $total ? ($page - 1) * $per_page + 1 : 0;
$to   = $total ? $from + $shown - 1 : 0;

// Build "?q=para&status=Active&page=3" from the filters plus the page number.
// Empty filters are left out so the URL stays short.
$pageUrl = function (int $p) use ($baseUrl, $filters): string {
    $query = array_filter($filters, fn($value) => $value !== '' && $value !== null);
    $query['page'] = $p;
    return $baseUrl . '?' . http_build_query($query);
};
?>
<div class="pagination-row">
    <span class="pagination-info">Showing <?= $from ?> to <?= $to ?> of <?= $total ?> <?= e($label) ?></span>
    <?php if ($pages > 1): ?>
    <div class="pagination-buttons">
        <?php if ($page > 1): ?>
            <a class="page-btn" href="<?= e($pageUrl($page - 1)) ?>" title="Previous"><?= icon('chevron-right', 'material-symbols-outlined', 'font-size:18px; transform:rotate(180deg);') ?></a>
        <?php endif; ?>

        <?php for ($p = 1; $p <= $pages; $p++): ?>
            <a class="page-btn<?= $p === $page ? ' active' : '' ?>" href="<?= e($pageUrl($p)) ?>"><?= $p ?></a>
        <?php endfor; ?>

        <?php if ($page < $pages): ?>
            <a class="page-btn" href="<?= e($pageUrl($page + 1)) ?>" title="Next"><?= icon('chevron-right', 'material-symbols-outlined', 'font-size:18px;') ?></a>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
