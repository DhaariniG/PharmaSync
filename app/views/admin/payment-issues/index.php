<?php
/**
 * Payment Issues. Variables: $issues, $summary, $status, $statuses, paging.
 * The only action is "Mark resolved" (POST) on Open rows, with a note.
 */
require __DIR__ . '/../partials/layout_top.php';
?>

<div class="page-head">
    <div>
        <h1>Payment Issues</h1>
        <p>Money to settle by hand: refunds owed to customers and cash-on-delivery shortfalls. Mark each one resolved once it is done.</p>
    </div>
    <div class="page-head-actions">
        <span class="stat-pill<?= $summary['issues'] > 0 ? ' warn' : '' ?>">
            <?= (int) $summary['issues'] ?> open, <?= e(money($summary['total'])) ?>
        </span>
    </div>
</div>

<div class="panel">
    <form class="filter-bar filter-form" method="get" action="<?= url('/admin/payment-issues') ?>">
        <select name="status" aria-label="Status">
            <?php foreach ($statuses as $option): ?>
                <option value="<?= e($option) ?>" <?= $status === $option ? 'selected' : '' ?>><?= e($option) ?></option>
            <?php endforeach; ?>
            <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All</option>
        </select>
        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
    </form>

    <div class="ui-table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Date</th>
                <th>Order</th>
                <th>Customer</th>
                <th>Type</th>
                <th>Amount</th>
                <th>Details</th>
                <th>Status</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($issues)): ?>
            <tr><td colspan="8" class="empty-row">No payment issues found.</td></tr>
            <?php endif; ?>

            <?php foreach ($issues as $issue): ?>
            <tr>
                <td class="nowrap"><?= e(dt($issue['created_at'], 'M d, Y')) ?><div class="u-sub"><?= e(dt($issue['created_at'], 'g:i a')) ?></div></td>
                <td><a class="order-ref" href="<?= url('/admin/orders/detail?id=' . (int) $issue['online_order_id']) ?>"><?= e($issue['order_reference']) ?></a></td>
                <td>
                    <div class="u-name"><?= e($issue['customer_name']) ?></div>
                    <div class="u-sub"><?= e($issue['customer_phone'] ?? '-') ?></div>
                </td>
                <td><span class="badge <?= $issue['issue_type'] === Status::PAYMENT_ISSUE_REFUND_DUE ? 'badge-amber' : 'badge-red' ?>"><?= e(str_replace('_', ' ', $issue['issue_type'])) ?></span></td>
                <td class="nowrap"><?= e(money($issue['amount'])) ?></td>
                <td class="message">
                    <?= e($issue['details']) ?>
                    <?php if ($issue['gateway_reference'] !== null): ?><div class="u-sub">PayHere: <?= e($issue['gateway_reference']) ?></div><?php endif; ?>
                    <?php if ($issue['status'] === Status::PAYMENT_ISSUE_RESOLVED): ?>
                        <div class="u-sub">Resolved by <?= e($issue['resolved_by_name'] ?? '-') ?>, <?= e(dt($issue['resolved_at'])) ?>: <?= e($issue['resolution_note']) ?></div>
                    <?php endif; ?>
                </td>
                <td><span class="badge <?= $issue['status'] === Status::PAYMENT_ISSUE_OPEN ? 'badge-amber' : 'badge-green' ?>"><?= e($issue['status']) ?></span></td>
                <td>
                    <?php if ($issue['status'] === Status::PAYMENT_ISSUE_OPEN): ?>
                    <form class="inline-form" method="post" action="<?= url('/admin/payment-issues/resolve') ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="issue_id" value="<?= (int) $issue['issue_id'] ?>">
                        <input type="text" name="resolution_note" maxlength="<?= (int) PaymentIssue::NOTE_MAX ?>" required
                               placeholder="What was done (e.g. refund reference)" aria-label="Resolution note">
                        <button type="submit" class="btn btn-outline btn-sm"><i data-lucide="check"></i> Mark resolved</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <?php
    $shown   = count($issues);
    $label   = 'issues';
    $baseUrl = url('/admin/payment-issues');
    $filters = ['status' => $status];
    require __DIR__ . '/../partials/pagination.php';
    ?>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
