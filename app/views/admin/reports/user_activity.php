<?php
/**
 * User activity report (audit log). Variables: $report (rows = per user,
 * by_module, totals), $filters, $form_url, $csv_url.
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
    <div class="panel-header"><h2>Per user</h2></div>
    <div class="ui-table-wrap">
    <table class="data-table report-table">
        <thead>
            <tr>
                <th>User</th>
                <th>Role</th>
                <th class="num">Actions</th>
                <th class="num">Logins</th>
                <th>Last Action</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($report['rows'])): ?>
            <tr><td colspan="5" class="empty-row">No activity in this period.</td></tr>
            <?php endif; ?>
            <?php foreach ($report['rows'] as $row): ?>
            <tr>
                <td><?= e($row['full_name']) ?></td>
                <td><?= e(str_replace('_', ' ', $row['role'])) ?></td>
                <td class="num"><?= (int) $row['actions'] ?></td>
                <td class="num"><?= (int) $row['logins'] ?></td>
                <td><?= e(dt($row['last_action'], 'd M Y, g:i a')) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <td>Total (<?= (int) $t['users'] ?> users)</td>
                <td></td>
                <td class="num"><?= (int) $t['actions'] ?></td>
                <td class="num"><?= (int) $t['logins'] ?></td>
                <td></td>
            </tr>
        </tfoot>
    </table>
    </div>
</div>

<div class="panel section-gap">
    <div class="panel-header"><h2>Per module</h2></div>
    <div class="ui-table-wrap">
    <table class="data-table report-table">
        <thead>
            <tr><th>Module</th><th class="num">Users</th><th class="num">Actions</th><th>Share</th></tr>
        </thead>
        <tbody>
            <?php if (empty($report['by_module'])): ?>
            <tr><td colspan="4" class="empty-row">No activity in this period.</td></tr>
            <?php endif; ?>
            <?php foreach ($report['by_module'] as $row): ?>
            <?php $percent = $t['actions'] > 0 ? round($row['actions'] * 100 / $t['actions']) : 0; ?>
            <tr>
                <td><?= e(str_replace('_', ' ', $row['module'])) ?></td>
                <td class="num"><?= (int) $row['users'] ?></td>
                <td class="num"><?= (int) $row['actions'] ?></td>
                <td class="share-cell"><span class="bar-track"><span class="bar-fill" style="width: <?= (int) $percent ?>%"></span></span> <?= (int) $percent ?>%</td>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr><td>Total</td><td></td><td class="num"><?= (int) $t['actions'] ?></td><td></td></tr>
        </tfoot>
    </table>
    </div>
</div>
<p class="report-note">From the audit log. Opening this report also writes one audit row, so it counts itself.</p>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
