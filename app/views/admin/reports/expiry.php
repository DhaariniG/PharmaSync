<?php
/**
 * Expiry report (same data as the Inventory Manager's: InventoryReport).
 * Variables: $report (rows, totals), $filters (days), $windows, $form_url, $csv_url.
 */
$subtitle = 'Expired or expiring within ' . (int) $filters['days'] . ' days';
$t = $report['totals'];
require __DIR__ . '/../partials/layout_top.php';
require __DIR__ . '/_header.php';
?>

<form class="report-filters no-print" method="get" action="<?= e($form_url) ?>">
    <select name="days" aria-label="Window">
        <?php foreach ($windows as $window): ?>
            <option value="<?= (int) $window ?>" <?= (int) $filters['days'] === (int) $window ? 'selected' : '' ?>>Next <?= (int) $window ?> days</option>
        <?php endforeach; ?>
        <?php if (!in_array((int) $filters['days'], $windows, true)): ?>
            <option value="<?= (int) $filters['days'] ?>" selected>Next <?= (int) $filters['days'] ?> days</option>
        <?php endif; ?>
    </select>
    <button type="submit" class="btn btn-outline btn-sm">Apply</button>
</form>

<div class="panel">
    <div class="ui-table-wrap">
    <table class="data-table report-table">
        <thead>
            <tr>
                <th>Medicine</th>
                <th>Batch</th>
                <th>Supplier</th>
                <th>Expiry Date</th>
                <th class="num">Days Left</th>
                <th class="num">Quantity</th>
                <th class="num">Value at Risk</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($report['rows'])): ?>
            <tr><td colspan="7" class="empty-row">No batches with stock expire in this window.</td></tr>
            <?php endif; ?>
            <?php foreach ($report['rows'] as $row): ?>
            <?php $daysLeft = (int) $row['days_left']; ?>
            <tr>
                <td><?= e($row['medicine_name']) ?></td>
                <td><?= e($row['batch_number']) ?></td>
                <td><?= e($row['supplier_name']) ?></td>
                <td><?= e(dt($row['expiry_date'], 'd M Y')) ?></td>
                <td class="num<?= $daysLeft < 0 ? ' below' : '' ?>"><?= $daysLeft < 0 ? 'Expired' : $daysLeft ?></td>
                <td class="num"><?= (int) $row['quantity'] ?></td>
                <td class="num"><?= money($row['value_at_risk']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <td>Total (<?= (int) $t['batches'] ?> batches, <?= (int) $t['expired'] ?> expired)</td>
                <td></td><td></td><td></td><td></td>
                <td class="num"><?= (int) $t['quantity'] ?></td>
                <td class="num"><?= money($t['value_at_risk']) ?></td>
            </tr>
        </tfoot>
    </table>
    </div>
</div>
<p class="report-note">Value at risk = quantity &times; purchase price. Only batches that still hold stock are listed.</p>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
