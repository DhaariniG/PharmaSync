<?php
/**
 * Sales report. Variables: $report (rows, totals), $filters, $form_url, $csv_url.
 * Only Successful payments count as sales.
 */
$subtitle = dt($filters['date_from'], 'd M Y') . ' to ' . dt($filters['date_to'], 'd M Y');
$t = $report['totals'];
require __DIR__ . '/../partials/layout_top.php';
require __DIR__ . '/_header.php';
?>

<form class="report-filters no-print" method="get" action="<?= e($form_url) ?>">
    <input type="date" name="date_from" value="<?= e($filters['date_from']) ?>" aria-label="From">
    <input type="date" name="date_to" value="<?= e($filters['date_to']) ?>" aria-label="To">
    <button type="submit" class="btn btn-outline btn-sm">Apply</button>
</form>

<div class="panel">
    <div class="ui-table-wrap">
    <table class="data-table report-table">
        <thead>
            <tr>
                <th>Date</th>
                <th class="num">Payments</th>
                <th class="num">Online</th>
                <th class="num">Counter</th>
                <th class="num">Cash</th>
                <th class="num">Card</th>
                <th class="num">PayHere</th>
                <th class="num">Total</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($report['rows'])): ?>
            <tr><td colspan="8" class="empty-row">No successful payments in this period.</td></tr>
            <?php endif; ?>
            <?php foreach ($report['rows'] as $row): ?>
            <tr>
                <td><?= e(dt($row['sale_day'], 'D, d M Y')) ?></td>
                <td class="num"><?= (int) $row['payments'] ?></td>
                <td class="num"><?= money($row['online']) ?></td>
                <td class="num"><?= money($row['counter']) ?></td>
                <td class="num"><?= money($row['cash']) ?></td>
                <td class="num"><?= money($row['card']) ?></td>
                <td class="num"><?= money($row['gateway']) ?></td>
                <td class="num"><b><?= money($row['total']) ?></b></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <td>Total</td>
                <td class="num"><?= (int) $t['payments'] ?></td>
                <td class="num"><?= money($t['online']) ?></td>
                <td class="num"><?= money($t['counter']) ?></td>
                <td class="num"><?= money($t['cash']) ?></td>
                <td class="num"><?= money($t['card']) ?></td>
                <td class="num"><?= money($t['gateway']) ?></td>
                <td class="num"><?= money($t['total']) ?></td>
            </tr>
        </tfoot>
    </table>
    </div>
</div>

<?php if ($t['total'] > 0): ?>
<!-- Simple CSS bars, no chart library: width = share of the total. -->
<div class="panel section-gap bars-panel">
    <h2>Share of sales</h2>
    <?php foreach (['online' => 'Online', 'counter' => 'Counter', 'cash' => 'Cash', 'card' => 'Card', 'gateway' => 'PayHere'] as $key => $name): ?>
    <?php $percent = round($t[$key] * 100 / $t['total']); ?>
    <div class="bar-row">
        <span class="bar-name"><?= e($name) ?></span>
        <span class="bar-track"><span class="bar-fill" style="width: <?= (int) $percent ?>%"></span></span>
        <span class="bar-value"><?= (int) $percent ?>%</span>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<p class="report-note">Sales = payments with status Successful, by payment date. Pending (e.g. Cash on Delivery not yet collected), Failed and Refunded payments are not counted. Online = payments for website orders, Counter = payments for POS sales.</p>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
