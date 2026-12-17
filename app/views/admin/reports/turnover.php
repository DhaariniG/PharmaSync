<?php
/**
 * Inventory turnover report. Variables: $report (rows, totals), $filters, $form_url, $csv_url.
 * turnover is NULL when there is no sellable stock (cannot divide by 0).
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

<div class="formula-note">
    <b>How it is worked out:</b>
    Turnover = units sold in the period &divide; sellable stock now.<br>
    <i>Units sold</i> = units taken out of stock for online and counter orders in the period, minus units put back
    when such an order was cancelled (from the stock log, <code>stock_changes</code> rows that point at an order).
    <i>Sellable stock</i> = Available, unexpired batches with quantity &gt; 0.
    A turnover of 2.0 means twice the current stock was sold in the period (a fast mover); 0 means nothing sold.
    "No stock" means nothing is left to divide by.
</div>

<div class="panel">
    <div class="ui-table-wrap">
    <table class="data-table report-table">
        <thead>
            <tr>
                <th>Medicine</th>
                <th>Category</th>
                <th class="num">Units Sold</th>
                <th class="num">Sellable Stock Now</th>
                <th class="num">Turnover</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($report['rows'])): ?>
            <tr><td colspan="5" class="empty-row">No medicine had sales or stock in this period.</td></tr>
            <?php endif; ?>
            <?php foreach ($report['rows'] as $row): ?>
            <tr>
                <td><?= e($row['name']) ?><?= $row['status'] !== Status::MEDICINE_ACTIVE ? ' <span class="muted">(' . e($row['status']) . ')</span>' : '' ?></td>
                <td><?= e($row['category_name']) ?></td>
                <td class="num"><?= (int) $row['units_sold'] ?></td>
                <td class="num"><?= (int) $row['stock'] ?></td>
                <td class="num"><?= $row['turnover'] === null ? '<span class="muted">No stock</span>' : e(number_format($row['turnover'], 2)) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <td>Total (<?= (int) $t['medicines'] ?> medicines)</td>
                <td></td>
                <td class="num"><?= (int) $t['units_sold'] ?></td>
                <td class="num"><?= (int) $t['stock'] ?></td>
                <td class="num"><?= $t['turnover'] === null ? '-' : e(number_format($t['turnover'], 2)) ?></td>
            </tr>
        </tfoot>
    </table>
    </div>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
