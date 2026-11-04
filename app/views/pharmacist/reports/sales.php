<?php
/*
 * Pharmacist sales report (counter / POS sales, read only).
 * Expects: $report (null when the dates are wrong), $filters
 * (date_from, date_to), $error, $csv_url.
 * Only Successful payments count; cancelled or refunded sales are shown
 * on their own line and are not in the totals.
 */
$methodTotal = $report ? $report['totals']['revenue'] : 0;
?>
<section class="queue-card report-card">
    <div class="report-head">
        <div>
            <h3>Counter Sales Report</h3>
            <?php if ($report): ?>
                <p class="queue-count">
                    <?= e(dt($filters['date_from'], 'd M Y')) ?> to <?= e(dt($filters['date_to'], 'd M Y')) ?>
                    &middot; generated <?= e(date('d M Y, g:i a')) ?> by <?= e(Session::name()) ?>
                </p>
            <?php endif; ?>
        </div>
        <?php if ($report): ?>
            <div class="report-actions no-print">
                <button type="button" class="btn-outline" onclick="window.print()"><i data-lucide="printer"></i> Print / Save as PDF</button>
                <a href="<?= e($csv_url) ?>" class="btn-action-review"><i data-lucide="download"></i> Download CSV</a>
            </div>
        <?php endif; ?>
    </div>

    <form method="GET" action="<?= e(url('/pharmacist/reports/sales')) ?>" class="queue-filter-form no-print">
        <label>From <input type="date" name="date_from" value="<?= e($filters['date_from']) ?>"></label>
        <label>To <input type="date" name="date_to" value="<?= e($filters['date_to']) ?>"></label>
        <button type="submit" class="btn-action-review">Apply</button>
        <a href="<?= e(url('/pharmacist/reports/sales')) ?>" class="queue-clear">This month</a>
    </form>

    <?php if ($error !== ''): ?>
        <p class="report-error"><?= e($error) ?></p>
    <?php else: ?>

        <div class="report-summary">
            <div class="summary-box">
                <span>Completed sales</span>
                <b><?= (int) $report['totals']['sales'] ?></b>
            </div>
            <div class="summary-box">
                <span>Total revenue</span>
                <b><?= e(money($report['totals']['revenue'])) ?></b>
            </div>
            <div class="summary-box muted-box">
                <span>Cancelled / refunded (not counted)</span>
                <b><?= (int) $report['undone']['sales'] ?> &middot; <?= e(money($report['undone']['revenue'])) ?></b>
            </div>
        </div>

        <h4 class="report-section-title">Revenue by payment method</h4>
        <div class="table-responsive">
            <div class="ui-table-wrap">
            <table class="custom-table">
                <thead>
                    <tr><th>Payment method</th><th class="num">Sales</th><th class="num">Revenue</th><th>Share</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($report['by_method'] as $method => $row): ?>
                        <?php $percent = $methodTotal > 0 ? round($row['revenue'] * 100 / $methodTotal) : 0; ?>
                        <tr>
                            <td><?= e(str_replace('_', ' ', $method)) ?></td>
                            <td class="num"><?= (int) $row['sales'] ?></td>
                            <td class="num"><?= e(money($row['revenue'])) ?></td>
                            <td>
                                <!-- Simple CSS bar, no chart library: width = share of the revenue. -->
                                <span class="bar-track"><span class="bar-fill" style="width: <?= (int) $percent ?>%"></span></span>
                                <?= (int) $percent ?>%
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td>Total</td>
                        <td class="num"><?= (int) $report['totals']['sales'] ?></td>
                        <td class="num"><?= e(money($report['totals']['revenue'])) ?></td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
            </div>
        </div>

        <h4 class="report-section-title">Top <?= PharmacistReport::TOP_LIMIT ?> medicines by quantity sold</h4>
        <div class="table-responsive">
            <div class="ui-table-wrap">
            <table class="custom-table">
                <thead>
                    <tr><th>#</th><th>Medicine</th><th class="num">Quantity sold</th><th class="num">Revenue</th></tr>
                </thead>
                <tbody>
                    <?php if (empty($report['top'])): ?>
                        <tr><td colspan="4" class="queue-empty">No completed counter sales in this period.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($report['top'] as $i => $row): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><?= e($row['name']) ?></td>
                            <td class="num"><?= (int) $row['quantity'] ?></td>
                            <td class="num"><?= e(money($row['revenue'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>

        <p class="report-note">
            Counter (POS) sales by sale date. Only sales whose payment is Successful are counted.
            A cancelled or refunded sale has a Refunded payment; it is shown above on its own line
            and is not part of the totals or the top medicines. Online orders are in the Admin's sales report.
        </p>
    <?php endif; ?>
</section>
