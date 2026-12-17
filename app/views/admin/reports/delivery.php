<?php
/**
 * Delivery report. Variables: $report (rows = per partner, by_status, totals),
 * $filters, $form_url, $csv_url.
 */
$subtitle = 'Deliveries created ' . dt($filters['date_from'], 'd M Y') . ' to ' . dt($filters['date_to'], 'd M Y');
$t = $report['totals'];

// Minutes -> "3 h 20 min" (or "-" when nothing was delivered).
$duration = function ($minutes): string {
    if ($minutes === null) {
        return '-';
    }
    $minutes = (int) round($minutes);
    return intdiv($minutes, 60) . ' h ' . ($minutes % 60) . ' min';
};
require __DIR__ . '/../partials/layout_top.php';
require __DIR__ . '/_header.php';
?>

<form class="report-filters no-print" method="get" action="<?= e($form_url) ?>">
    <input type="date" name="date_from" value="<?= e($filters['date_from']) ?>" aria-label="From">
    <input type="date" name="date_to" value="<?= e($filters['date_to']) ?>" aria-label="To">
    <button type="submit" class="btn btn-outline btn-sm">Apply</button>
</form>

<div class="summary-row">
    <div class="summary-box"><span>Deliveries</span><b><?= (int) $t['deliveries'] ?></b></div>
    <div class="summary-box"><span>Success rate</span><b><?= $t['success_rate'] === null ? '-' : e($t['success_rate']) . '%' ?></b></div>
    <div class="summary-box"><span>Avg. assigned to delivered</span><b><?= e($duration($t['avg_minutes'])) ?></b></div>
    <div class="summary-box"><span>Not assigned yet</span><b><?= (int) $t['unassigned'] ?></b></div>
</div>

<div class="panel">
    <div class="panel-header"><h2>By status</h2></div>
    <div class="ui-table-wrap">
    <table class="data-table report-table">
        <thead><tr><th>Status</th><th class="num">Deliveries</th><th>Share</th></tr></thead>
        <tbody>
            <?php foreach ($report['by_status'] as $status => $count): ?>
            <?php $percent = $t['deliveries'] > 0 ? round($count * 100 / $t['deliveries']) : 0; ?>
            <tr>
                <td><?= e(str_replace('_', ' ', $status)) ?></td>
                <td class="num"><?= (int) $count ?></td>
                <td class="share-cell"><span class="bar-track"><span class="bar-fill" style="width: <?= (int) $percent ?>%"></span></span> <?= (int) $percent ?>%</td>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr><td>Total</td><td class="num"><?= (int) $t['deliveries'] ?></td><td></td></tr>
        </tfoot>
    </table>
    </div>
</div>

<div class="panel section-gap">
    <div class="panel-header"><h2>By Delivery Partner</h2></div>
    <div class="ui-table-wrap">
    <table class="data-table report-table">
        <thead>
            <tr>
                <th>Delivery Partner</th>
                <th class="num">Deliveries</th>
                <th class="num">Delivered</th>
                <th class="num">Failed</th>
                <th class="num">Open Now</th>
                <th class="num">Success Rate</th>
                <th class="num">Avg. Time</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($report['rows'])): ?>
            <tr><td colspan="7" class="empty-row">No assigned deliveries in this period.</td></tr>
            <?php endif; ?>
            <?php foreach ($report['rows'] as $row): ?>
            <tr>
                <td><?= e($row['partner_name']) ?></td>
                <td class="num"><?= (int) $row['total'] ?></td>
                <td class="num"><?= (int) $row['delivered'] ?></td>
                <td class="num<?= (int) $row['failed'] > 0 ? ' below' : '' ?>"><?= (int) $row['failed'] ?></td>
                <td class="num"><?= (int) $row['open_now'] ?></td>
                <td class="num"><?= $row['success_rate'] === null ? '-' : e($row['success_rate']) . '%' ?></td>
                <td class="num"><?= e($duration($row['avg_minutes'] === null ? null : (float) $row['avg_minutes'])) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <td>All deliveries</td>
                <td class="num"><?= (int) $t['deliveries'] ?></td>
                <td class="num"><?= (int) $t['delivered'] ?></td>
                <td class="num"><?= (int) $t['failed'] ?></td>
                <td></td>
                <td class="num"><?= $t['success_rate'] === null ? '-' : e($t['success_rate']) . '%' ?></td>
                <td class="num"><?= e($duration($t['avg_minutes'])) ?></td>
            </tr>
        </tfoot>
    </table>
    </div>
</div>
<p class="report-note">
    Success rate = Delivered &divide; (Delivered + Failed); deliveries still on the way are not counted.
    Average time = from <code>assigned_at</code> to <code>delivered_at</code> for Delivered rows. For a delivery that
    failed and was re-assigned, the time starts at the last assignment. Pending deliveries have no partner yet, so
    the "All deliveries" row can be higher than the sum of the partner rows.
</p>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
