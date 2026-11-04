<?php
/**
 * Stock movement report: units in / out / net per medicine for a date range.
 * Variables: $report (rows, totals), $filters, $medicines, $csv_url
 */
$medicineName = 'All medicines';
foreach ($medicines as $medicine) {
    if ((string) $medicine['medicine_id'] === (string) $filters['medicine_id']) {
        $medicineName = $medicine['name'];
    }
}
$totals = $report['totals'];
?>
<main class="main-content">
    <div class="content-area">

        <div class="report-header">
            <div>
                <h1 class="page-title">Stock Movement Report</h1>
                <p class="page-subtitle">
                    Generated <?= e(date('d M Y, g:i a')) ?> &middot;
                    <?= e(dt($filters['date_from'], 'd M Y')) ?> to <?= e(dt($filters['date_to'], 'd M Y')) ?> &middot;
                    <?= e($medicineName) ?>
                </p>
            </div>
            <div class="report-actions no-print">
                <a class="btn-secondary" href="<?= url('/InventoryManager/reports') ?>">Back to Reports</a>
                <button type="button" class="btn-secondary" onclick="window.print()">Print / Save as PDF</button>
                <a class="btn-primary" href="<?= e($csv_url) ?>">Download CSV</a>
            </div>
        </div>

        <form class="report-filters no-print" method="get" action="<?= url('/InventoryManager/reports/stock-movement') ?>">
            <input type="date" name="date_from" value="<?= e($filters['date_from']) ?>" aria-label="From">
            <input type="date" name="date_to" value="<?= e($filters['date_to']) ?>" aria-label="To">
            <select name="medicine_id" aria-label="Medicine">
                <option value="">All medicines</option>
                <?php foreach ($medicines as $medicine): ?>
                    <option value="<?= (int) $medicine['medicine_id'] ?>"
                        <?= (string) $filters['medicine_id'] === (string) $medicine['medicine_id'] ? 'selected' : '' ?>>
                        <?= e($medicine['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn-secondary">Apply</button>
        </form>

        <div class="ui-table-wrap">
        <table class="report-table">
            <thead>
                <tr>
                    <th>Medicine</th>
                    <th class="num">Movements</th>
                    <th class="num">Units In</th>
                    <th class="num">Units Out</th>
                    <th class="num">Net Change</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($report['rows'])): ?>
                <tr><td colspan="5" class="empty-row">No stock movements in this period.</td></tr>
                <?php endif; ?>
                <?php foreach ($report['rows'] as $row): ?>
                <?php $net = (int) $row['net']; ?>
                <tr>
                    <td><?= e($row['medicine_name']) ?></td>
                    <td class="num"><?= (int) $row['movements'] ?></td>
                    <td class="num"><?= (int) $row['units_in'] ?></td>
                    <td class="num"><?= (int) $row['units_out'] ?></td>
                    <td class="num<?= $net < 0 ? ' below' : '' ?>"><?= $net > 0 ? '+' . $net : $net ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td>Total</td>
                    <td class="num"><?= (int) $totals['movements'] ?></td>
                    <td class="num"><?= (int) $totals['units_in'] ?></td>
                    <td class="num"><?= (int) $totals['units_out'] ?></td>
                    <td class="num"><?= (int) $totals['net'] > 0 ? '+' . (int) $totals['net'] : (int) $totals['net'] ?></td>
                </tr>
            </tfoot>
        </table>
        </div>
        <p class="report-note">From the stock log (stock_changes): receipts, sales, returns, corrections and disposals.</p>
    </div>
</main>
