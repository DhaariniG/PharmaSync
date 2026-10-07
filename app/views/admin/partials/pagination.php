<?php
/**
 * Page links for the Admin lists. Keeps the current filters in each link,
 * so going to page 2 does not lose the search.
 *
 * Variables it expects:
 *   $page, $pages, $total, $shown, $per_page
 *   $label   - what the rows are, e.g. 'accounts'
 *   $baseUrl - the list URL without a query string
 *   $filters - the current filters (name => value)
 */
$from = $total ? ($page - 1) * $per_page + 1 : 0;
$to   = $total ? $from + $shown - 1 : 0;

// "?q=x&role=Pharmacist&page=3" from the non-empty filters plus the page number.
$pageUrl = function (int $p) use ($baseUrl, $filters): string {
    $query = array_filter($filters, fn($value) => $value !== '' && $value !== null);
    $query['page'] = $p;
    return $baseUrl . '?' . http_build_query($query);
};
?>
<div class="pager">
    <span>Showing <?= $from ?> to <?= $to ?> of <?= $total ?> <?= e($label) ?></span>
    <?php if ($pages > 1): ?>
    <div class="pager-btns">
        <?php if ($page > 1): ?>
            <a class="pager-link" href="<?= e($pageUrl($page - 1)) ?>" title="Previous"><i data-lucide="chevron-left"></i></a>
        <?php endif; ?>
        <?php for ($p = 1; $p <= $pages; $p++): ?>
            <a class="pager-link<?= $p === $page ? ' active' : '' ?>" href="<?= e($pageUrl($p)) ?>"><?= $p ?></a>
        <?php endfor; ?>
        <?php if ($page < $pages): ?>
            <a class="pager-link" href="<?= e($pageUrl($page + 1)) ?>" title="Next"><i data-lucide="chevron-right"></i></a>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
