<?php
/**
 * Reports home: one card per report. Each card is a small GET form, so the
 * chosen dates go in the URL of the report page.
 * Variables: $default_from, $default_to, $recent (last reports this Admin ran).
 */
$reports = [
    ['sales',          'Sales',               'banknote',       'Successful payments per day: online vs counter, by payment method.', true],
    ['turnover',       'Inventory Turnover',  'refresh-cw',     'Units sold in the period divided by the sellable stock now, per medicine.', true],
    ['stock-movement', 'Stock Movement',      'arrow-left-right', 'Units in, out and net change per medicine (stock log).', true],
    ['expiry',         'Expiry',              'calendar-x',     'Batches with stock that are expired or expire soon, with value at risk.', false],
    ['user-activity',  'User Activity',       'activity',       'Audit log actions per user and per module.', true],
    ['delivery',       'Delivery',            'truck',          'Deliveries by status and by partner, success rate and time to deliver.', true],
];
require __DIR__ . '/../partials/layout_top.php';
?>

<div class="page-head">
    <div>
        <h1>Reports</h1>
        <p>Every report is built from the live database. Each one can be printed / saved as PDF or downloaded as CSV.</p>
    </div>
</div>

<div class="report-grid">
    <?php foreach ($reports as $report): ?>
    <form class="panel report-card" method="get" action="<?= url('/admin/reports/' . $report[0]) ?>">
        <div class="report-card-head">
            <span class="report-icon"><i data-lucide="<?= e($report[2]) ?>"></i></span>
            <h2><?= e($report[1]) ?></h2>
        </div>
        <p><?= e($report[3]) ?></p>
        <?php if ($report[4]): ?>
        <div class="report-dates">
            <input type="date" name="date_from" value="<?= e($default_from) ?>" aria-label="From">
            <input type="date" name="date_to" value="<?= e($default_to) ?>" aria-label="To">
        </div>
        <?php else: ?>
        <p class="report-hint">Window: the near-expiry setting (change it on the report page).</p>
        <?php endif; ?>
        <button type="submit" class="btn btn-primary btn-sm">Open report</button>
    </form>
    <?php endforeach; ?>
</div>

<section class="panel section-gap">
    <div class="panel-header"><h2><i data-lucide="history"></i> Your recent reports</h2></div>
    <div class="ui-table-wrap">
    <table class="data-table">
        <thead><tr><th>When</th><th>Report</th></tr></thead>
        <tbody>
            <?php if (empty($recent)): ?>
            <tr><td colspan="2" class="empty-row">You have not generated a report yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($recent as $row): ?>
            <tr>
                <td class="nowrap"><?= e(dt($row['created_at'], 'M d, Y g:i a')) ?></td>
                <td><?= e($row['description']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</section>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
