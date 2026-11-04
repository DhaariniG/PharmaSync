<?php
/**
 * Expiry report: batches with stock that are expired or expire within $days.
 * Variables: $report (rows, totals), $days, $windows, $csv_url
 */
?>
<main class="main-content">
    <div class="content-area">

        <div class="report-header">
            <div>
                <h1 class="page-title">Expiry Report</h1>
                <p class="page-subtitle">
                    Generated <?= e(date('d M Y, g:i a')) ?> &middot;
                    expired, or expiring within <?= (int) $days ?> days (by <?= e(date('d M Y', strtotime('+' . $days . ' days'))) ?>)
                </p>
            </div>
            <div class="report-actions no-print">
                <a class="btn-secondary" href="<?= url('/InventoryManager/reports') ?>">Back to Reports</a>
                <button type="button" class="btn-secondary" onclick="window.print()">Print / Save as PDF</button>
                <a class="btn-primary" href="<?= e($csv_url) ?>">Download CSV</a>
            </div>
        </div>

        <form class="report-filters no-print" method="get" action="<?= url('/InventoryManager/reports/expiry') ?>">
            <select name="days" aria-label="Expiry window">
                <?php foreach ($windows as $window): ?>
                    <option value="<?= (int) $window ?>" <?= $window === $days ? 'selected' : '' ?>>Next <?= (int) $window ?> days</option>
                <?php endforeach; ?>
                <?php if (!in_array($days, $windows, true)): ?>
                    <option value="<?= (int) $days ?>" selected>Next <?= (int) $days ?> days</option>
                <?php endif; ?>
            </select>
            <button type="submit" class="btn-secondary">Apply</button>
        </form>

        <div class="ui-table-wrap">
        <table class="report-table">
            <thead>
                <tr>
                    <th>Medicine</th>
                    <th>Batch</th>
                    <th>Supplier</th>
                    <th>Expiry Date</th>
                    <th class="num">Days Left</th>
                    <th class="num">Quantity at Risk</th>
                    <th class="num">Value at Risk</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($report['rows'])): ?>
                <tr><td colspan="7" class="empty-row">No batches are expired or expiring in this window.</td></tr>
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
                    <td colspan="5">Total: <?= (int) $report['totals']['batches'] ?> batches (<?= (int) $report['totals']['expired'] ?> already expired)</td>
                    <td class="num"><?= (int) $report['totals']['quantity'] ?></td>
                    <td class="num"><?= money($report['totals']['value_at_risk']) ?></td>
                </tr>
            </tfoot>
        </table>
        </div>
        <p class="report-note">Value at risk = quantity x purchase price of the batch.</p>
    </div>
</main>
