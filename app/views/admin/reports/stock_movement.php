<?php
/**
 * Stock movement report (same data as the Inventory Manager's: InventoryReport).
 * Variables: $report (rows, totals), $filters, $medicines, $form_url, $csv_url.
 */
$medicineName = 'All medicines';
foreach ($medicines as $medicine) {
    if ((string) $medicine['medicine_id'] === (string) $filters['medicine_id']) {
        $medicineName = $medicine['name'];
    }
}
$subtitle = dt($filters['date_from'], 'd M Y') . ' to ' . dt($filters['date_to'], 'd M Y') . ' · ' . $medicineName;
$t = $report['totals'];
require __DIR__ . '/../partials/layout_top.php';
require __DIR__ . '/_header.php';
?>

<form class="report-filters no-print" method="get" action="<?= e($form_url) ?>">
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
    <button type="submit" class="btn btn-outline btn-sm">Apply</button>
</form>

<div class="panel">
    <div class="ui-table-wrap">
    <table class="data-table report-table">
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
                <td class="num"><?= (int) $t['movements'] ?></td>
                <td class="num"><?= (int) $t['units_in'] ?></td>
                <td class="num"><?= (int) $t['units_out'] ?></td>
                <td class="num"><?= (int) $t['net'] > 0 ? '+' . (int) $t['net'] : (int) $t['net'] ?></td>
            </tr>
        </tfoot>
    </table>
    </div>
</div>
<p class="report-note">From the stock log (stock_changes): receipts, sales, returns, corrections and disposals.</p>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
