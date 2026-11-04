<?php
/*
 * Medicine Availability (READ ONLY). Expects: $medicines (one page),
 * $categories, $filters (q, category, rx), $page, $pages, $total.
 * There are no add/edit/delete controls: the Inventory Manager owns medicines.
 */
$pageUrl = function (int $p) use ($filters): string {
    $query = array_filter([
        'q'        => $filters['q'],
        'category' => $filters['category'] ?: null,
        'rx'       => $filters['rx'],
        'stock'    => $filters['stock'],
        'page'     => $p > 1 ? $p : null,
    ], fn($v) => $v !== null && $v !== '');
    return url('/pharmacist/medicines') . ($query ? '?' . http_build_query($query) : '');
};
?>
<div class="card filter-card">
    <form method="GET" action="<?= e(url('/pharmacist/medicines')) ?>" class="filter-flex-container">
        <div class="search-input-wrapper">
            <i data-lucide="search" class="search-icon"></i>
            <input type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="Medicine or generic name">
        </div>
        <div class="select-wrapper">
            <select name="category" aria-label="Category">
                <option value="">All categories</option>
                <?php foreach ($categories as $catId => $catName): ?>
                    <option value="<?= (int) $catId ?>" <?= (int) $filters['category'] === $catId ? 'selected' : '' ?>><?= e($catName) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="select-wrapper">
            <select name="rx" aria-label="Prescription">
                <option value="">Rx and OTC</option>
                <option value="rx" <?= $filters['rx'] === 'rx' ? 'selected' : '' ?>>Prescription (Rx)</option>
                <option value="otc" <?= $filters['rx'] === 'otc' ? 'selected' : '' ?>>Over the counter (OTC)</option>
            </select>
        </div>
        <div class="select-wrapper">
            <select name="stock" aria-label="Stock">
                <option value="">Any stock level</option>
                <option value="low" <?= $filters['stock'] === 'low' ? 'selected' : '' ?>>Low stock only</option>
            </select>
        </div>
        <button type="submit" class="btn-apply"><i data-lucide="filter"></i> Apply</button>
    </form>
</div>

<div class="card table-card">
    <div class="med-table-head"><?= (int) $total ?> Active medicine<?= (int) $total === 1 ? '' : 's' ?> &middot; stock = sellable batches (Available, not expired)</div>
    <div class="table-wrapper">
        <div class="ui-table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Medicine</th>
                    <th>Category</th>
                    <th>Type</th>
                    <th>Price</th>
                    <th>Stock</th>
                    <th>In-stock alternates</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($medicines)): ?>
                    <tr><td colspan="6" class="text-muted med-empty">No medicines match these filters.</td></tr>
                <?php endif; ?>
                <?php foreach ($medicines as $m): ?>
                    <?php $stock = (int) $m['stock']; ?>
                    <tr>
                        <td>
                            <div class="font-medium"><?= e($m['name']) ?></div>
                            <div class="text-muted med-generic-line"><?= e($m['generic_name'] ?? '') ?></div>
                        </td>
                        <td><?= e($m['category_name']) ?></td>
                        <td><?= (int) $m['requires_prescription'] === 1 ? 'Rx' : 'OTC' ?></td>
                        <td><?= e(money($m['unit_price'])) ?></td>
                        <td class="<?= $stock === 0 ? 'med-out' : ($stock < (int) $m['reorder_level'] ? 'med-low' : 'med-ok') ?>">
                            <?= $stock ?><?= $stock === 0 ? ' (out)' : ($stock < (int) $m['reorder_level'] ? ' (low)' : '') ?>
                        </td>
                        <td class="text-muted"><?= e($m['alternates'] ?? '—') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>

<?php if ($pages > 1): ?>
    <nav class="med-pager" aria-label="Pages">
        <?php for ($p = 1; $p <= $pages; $p++): ?>
            <a href="<?= e($pageUrl($p)) ?>" class="<?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
        <?php endfor; ?>
    </nav>
<?php endif; ?>
