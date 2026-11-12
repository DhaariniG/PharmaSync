<?php
/*
 * Delivery issues (read only). Expects: $issues (one page), $filters
 * (type, date_from, date_to), $error, $page, $pages, $total.
 * Newest first. Each row opens the order details page.
 */
$hasFilter = $filters['type'] !== '' || $filters['date_from'] !== '' || $filters['date_to'] !== '';
$pageUrl = function (int $p) use ($filters): string {
    $query = array_filter($filters + ['page' => $p > 1 ? $p : ''], fn($v) => $v !== '');
    return url('/pharmacist/delivery-issues') . ($query ? '?' . http_build_query($query) : '');
};
?>
<section class="queue-card">
    <div class="card-title-group">
        <h3>Delivery Issues</h3>
        <span class="queue-count"><?= (int) $total ?> issue<?= (int) $total === 1 ? '' : 's' ?></span>
    </div>

    <form method="GET" action="<?= e(url('/pharmacist/delivery-issues')) ?>" class="queue-filter-form">
        <select name="type" aria-label="Issue type">
            <option value="">All issue types</option>
            <?php foreach (Status::ISSUE_TYPES as $type): ?>
                <option value="<?= e($type) ?>" <?= $filters['type'] === $type ? 'selected' : '' ?>><?= e(str_replace('_', ' ', $type)) ?></option>
            <?php endforeach; ?>
        </select>
        <label>From <input type="date" name="date_from" value="<?= e($filters['date_from']) ?>"></label>
        <label>To <input type="date" name="date_to" value="<?= e($filters['date_to']) ?>"></label>
        <button type="submit" class="btn-action-review">Filter</button>
        <?php if ($hasFilter): ?>
            <a href="<?= e(url('/pharmacist/delivery-issues')) ?>" class="queue-clear">Clear</a>
        <?php endif; ?>
    </form>

    <?php if ($error !== ''): ?>
        <p class="issue-error"><?= e($error) ?></p>
    <?php endif; ?>

    <div class="table-responsive">
        <div class="ui-table-wrap">
        <table class="custom-table">
            <thead>
                <tr>
                    <th>Reported</th>
                    <th>Order</th>
                    <th>Customer</th>
                    <th>Issue</th>
                    <th>Description</th>
                    <th>Delivery Partner</th>
                    <th>Delivery</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($issues)): ?>
                    <tr><td colspan="8" class="queue-empty">No delivery issues match this filter.</td></tr>
                <?php endif; ?>
                <?php foreach ($issues as $issue): ?>
                    <tr>
                        <td><?= e(dt($issue['reported_at'], 'M d, Y h:i A')) ?></td>
                        <td class="rx-code"><?= e($issue['order_reference']) ?></td>
                        <td><?= e($issue['customer_name']) ?> &middot; NIC <?= e(masked_nic($issue['customer_nic'] ?? null)) ?></td>
                        <td><span class="issue-type"><?= e(str_replace('_', ' ', $issue['issue_type'])) ?></span></td>
                        <td class="issue-text"><?= e($issue['description'] ?? '') ?></td>
                        <td><?= e($issue['partner_name']) ?></td>
                        <td><span class="status-tag <?= e(strtolower($issue['delivery_status'])) ?>"><?= e(str_replace('_', ' ', $issue['delivery_status'])) ?></span></td>
                        <td><a href="<?= e(url('/pharmacist/orders/' . (int) $issue['order_id'])) ?>" class="btn-action-review"><i data-lucide="eye"></i> Order</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>

    <?php if ($pages > 1): ?>
        <nav class="queue-pager" aria-label="Pages">
            <?php for ($p = 1; $p <= $pages; $p++): ?>
                <a href="<?= e($pageUrl($p)) ?>" class="<?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>
</section>
