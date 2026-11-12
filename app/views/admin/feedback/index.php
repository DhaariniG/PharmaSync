<?php
/**
 * Feedback & Complaints. Variables: $entries, $open_complaints, $filters,
 * $types, $statuses, paging.
 * The only action is "Mark resolved" (POST) on Pending rows.
 */
require __DIR__ . '/../partials/badges.php';
require __DIR__ . '/../partials/layout_top.php';
?>

<div class="page-head">
    <div>
        <h1>Feedback &amp; Complaints</h1>
        <p>Messages sent by customers. Mark an entry resolved once it has been dealt with.</p>
    </div>
    <div class="page-head-actions">
        <a class="stat-pill<?= $open_complaints > 0 ? ' warn' : '' ?>"
           href="<?= url('/admin/feedback?type=' . Status::FEEDBACK_TYPE_COMPLAINT . '&status=' . Status::FEEDBACK_PENDING) ?>">
            <?= (int) $open_complaints ?> unresolved <?= $open_complaints === 1 ? 'complaint' : 'complaints' ?>
        </a>
    </div>
</div>

<div class="panel">
    <form class="filter-bar filter-form" method="get" action="<?= url('/admin/feedback') ?>">
        <select name="type" aria-label="Type">
            <option value="">All types</option>
            <?php foreach ($types as $type): ?>
                <option value="<?= e($type) ?>" <?= $filters['type'] === $type ? 'selected' : '' ?>><?= e($type) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="status" aria-label="Status">
            <option value="">All statuses</option>
            <?php foreach ($statuses as $status): ?>
                <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e($status) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
        <a class="link-clear" href="<?= url('/admin/feedback') ?>">Clear</a>
    </form>

    <div class="ui-table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Date</th>
                <th>Customer</th>
                <th>Order</th>
                <th>Type</th>
                <th>Message</th>
                <th>Status</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($entries)): ?>
            <tr><td colspan="7" class="empty-row">No feedback or complaints found.</td></tr>
            <?php endif; ?>

            <?php foreach ($entries as $entry): ?>
            <tr>
                <td class="nowrap"><?= e(dt($entry['created_at'], 'M d, Y')) ?><div class="u-sub"><?= e(dt($entry['created_at'], 'g:i a')) ?></div></td>
                <td>
                    <div class="u-name"><?= e($entry['customer_name']) ?></div>
                    <div class="u-sub">NIC <?= e(masked_nic($entry['customer_nic'] ?? null)) ?></div>
                    <div class="u-sub"><?= e($entry['customer_email'] ?: '-') ?></div>
                </td>
                <td>
                    <?php if ($entry['order_reference']): ?>
                        <a class="order-ref" href="<?= url('/admin/orders/detail?id=' . (int) $entry['order_id']) ?>"><?= e($entry['order_reference']) ?></a>
                    <?php else: ?>
                        <span class="u-sub">-</span>
                    <?php endif; ?>
                </td>
                <td><span class="badge <?= $entry['type'] === Status::FEEDBACK_TYPE_COMPLAINT ? 'badge-red' : 'badge-cyan' ?>"><?= e($entry['type']) ?></span></td>
                <td class="message"><?= nl2br(e($entry['message'])) ?></td>
                <td><span class="badge <?= $feedbackBadge[$entry['status']] ?? 'badge-gray' ?>"><?= e($entry['status']) ?></span></td>
                <td>
                    <?php if ($entry['status'] === Status::FEEDBACK_PENDING): ?>
                    <form class="inline-form" method="post" action="<?= url('/admin/feedback/resolve') ?>"
                          onsubmit="return confirm('Mark this <?= e(strtolower($entry['type'])) ?> as resolved?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="feedback_id" value="<?= (int) $entry['feedback_id'] ?>">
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
    $shown   = count($entries);
    $label   = 'entries';
    $baseUrl = url('/admin/feedback');
    require __DIR__ . '/../partials/pagination.php';
    ?>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
