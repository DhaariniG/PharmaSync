<?php
/*
 * Online orders. Expects: $orders (one page), $filters (status, method, q),
 * $page, $pages, $total. Pending_review first, oldest first.
 */
$pageUrl = function (int $p) use ($filters): string {
    $query = array_filter([
        'status' => $filters['status'],
        'method' => $filters['method'],
        'q'      => $filters['q'],
        'page'   => $p > 1 ? $p : null,
    ], fn($v) => $v !== null && $v !== '');
    return url('/pharmacist/orders') . ($query ? '?' . http_build_query($query) : '');
};
?>
<section class="queue-card">
    <div class="card-title-group">
        <h3>Online Orders</h3>
        <span class="queue-count"><?= (int) $total ?> order<?= (int) $total === 1 ? '' : 's' ?></span>
    </div>

    <form method="GET" action="<?= e(url('/pharmacist/orders')) ?>" class="queue-filter-form">
        <div class="search-field-wrapper">
            <i data-lucide="search"></i>
            <input type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="Reference or customer name">
        </div>
        <select name="status" aria-label="Status">
            <option value="">All statuses</option>
            <?php foreach (Status::ORDER_STATUSES as $status): ?>
                <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e(str_replace('_', ' ', $status)) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="method" aria-label="Type">
            <option value="">Pickup and delivery</option>
            <?php foreach (Status::DELIVERY_METHODS as $method): ?>
                <option value="<?= e($method) ?>" <?= $filters['method'] === $method ? 'selected' : '' ?>><?= e($method) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn-action-review">Filter</button>
        <?php if ($filters['q'] !== '' || $filters['status'] !== '' || $filters['method'] !== ''): ?>
            <a href="<?= e(url('/pharmacist/orders')) ?>" class="queue-clear">Clear</a>
        <?php endif; ?>
    </form>

    <div class="table-responsive">
        <div class="ui-table-wrap">
        <table class="custom-table">
            <thead>
                <tr>
                    <th>Reference</th>
                    <th>Customer</th>
                    <th>Type</th>
                    <th>Items</th>
                    <th>Total</th>
                    <th>Status</th>
                    <th>Placed</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($orders)): ?>
                    <tr><td colspan="8" class="queue-empty">No orders match this filter.</td></tr>
                <?php endif; ?>
                <?php foreach ($orders as $o): ?>
                    <?php $forMember = $o['member_name'] !== null && $o['member_relationship'] !== Status::RELATIONSHIP_SELF; ?>
                    <tr>
                        <td class="rx-code"><?= e($o['order_reference']) ?></td>
                        <td>
                            <?= e($o['customer_name']) ?> &middot; NIC <?= e(masked_nic($o['customer_nic'] ?? null)) ?>
                            <?php if ($forMember): ?><div class="queue-count">for <?= e($o['member_name'] . ' (' . $o['member_relationship'] . ')') ?></div><?php endif; ?>
                        </td>
                        <td><?= e($o['delivery_method']) ?><?php if (pickup_label($o) !== null): ?><div class="queue-count"><?= e(pickup_label($o)) ?></div><?php endif; ?></td>
                        <td><?= (int) $o['item_count'] ?></td>
                        <td><?= e(money($o['total_amount'])) ?></td>
                        <td><span class="status-tag <?= e(strtolower($o['status'])) ?>"><?= e(str_replace('_', ' ', $o['status'])) ?></span></td>
                        <td><?= e(dt($o['created_at'], 'M d, Y h:i A')) ?></td>
                        <td><a href="<?= e(url('/pharmacist/orders/' . (int) $o['order_id'])) ?>" class="btn-action-review"><i data-lucide="eye"></i> Open</a></td>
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
