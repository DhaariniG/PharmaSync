<?php
/**
 * Inventory report: one row per medicine plus a total row.
 * Variables: $report (rows, totals), $filters, $categories, $statuses, $csv_url
 */
$categoryName = 'All categories';
foreach ($categories as $category) {
    if ((string) $category['category_id'] === (string) $filters['category_id']) {
        $categoryName = $category['category_name'];
    }
}
?>
<main class="main-content">
    <div class="content-area">

        <div class="report-header">
            <div>
                <h1 class="page-title">Inventory Report</h1>
                <p class="page-subtitle">
                    Generated <?= e(date('d M Y, g:i a')) ?> &middot;
                    <?= e($categoryName) ?> &middot; <?= e($filters['status'] === 'all' ? 'All statuses' : $filters['status'] . ' medicines') ?>
                </p>
            </div>
            <div class="report-actions no-print">
                <a class="btn-secondary" href="<?= url('/InventoryManager/reports') ?>">Back to Reports</a>
                <button type="button" class="btn-secondary" onclick="window.print()">Print / Save as PDF</button>
                <a class="btn-primary" href="<?= e($csv_url) ?>">Download CSV</a>
            </div>
        </div>

        <form class="report-filters no-print" method="get" action="<?= url('/InventoryManager/reports/inventory') ?>">
            <select name="category_id" aria-label="Category">
                <option value="">All categories</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= (int) $category['category_id'] ?>"
                        <?= (string) $filters['category_id'] === (string) $category['category_id'] ? 'selected' : '' ?>>
                        <?= e($category['category_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="status" aria-label="Status">
                <?php foreach ($statuses as $status): ?>
                    <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e($status) ?></option>
                <?php endforeach; ?>
                <option value="all" <?= $filters['status'] === 'all' ? 'selected' : '' ?>>All statuses</option>
            </select>
            <button type="submit" class="btn-secondary">Apply</button>
        </form>

        <div class="ui-table-wrap">
        <table class="report-table">
            <thead>
                <tr>
                    <th>Medicine</th>
                    <th>Category</th>
                    <th class="num">Sellable Stock</th>
                    <th class="num">Unsellable Stock</th>
                    <th class="num">Reorder Level</th>
                    <th>Status</th>
                    <th class="num">Stock Value</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($report['rows'])): ?>
                <tr><td colspan="7" class="empty-row">No medicines match these filters.</td></tr>
                <?php endif; ?>
                <?php foreach ($report['rows'] as $row): ?>
                <tr>
                    <td><?= e($row['name']) ?></td>
                    <td><?= e($row['category_name']) ?></td>
                    <td class="num<?= $row['stock'] < $row['reorder_level'] ? ' below' : '' ?>"><?= (int) $row['stock'] ?></td>
                    <td class="num"><?= (int) $row['unsellable'] ?></td>
                    <td class="num"><?= (int) $row['reorder_level'] ?></td>
                    <td><?= e($row['status']) ?></td>
                    <td class="num"><?= money($row['stock_value']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="2">Total: <?= (int) $report['totals']['medicines'] ?> medicines (<?= (int) $report['totals']['below'] ?> below reorder level)</td>
                    <td class="num"><?= (int) $report['totals']['stock'] ?></td>
                    <td class="num"><?= (int) $report['totals']['unsellable'] ?></td>
                    <td></td>
                    <td></td>
                    <td class="num"><?= money($report['totals']['stock_value']) ?></td>
                </tr>
            </tfoot>
        </table>
        </div>
        <p class="report-note">Sellable stock counts only Available batches with units left and at least <?= (int) InventoryBatch::minShelfLifeDays() ?> days before expiry. Unsellable stock is units past expiry or with fewer days left. Value is sellable stock at purchase price.</p>
    </div>
</main>
