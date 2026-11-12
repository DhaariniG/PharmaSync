<?php
/**
 * Deliveries list. Variables: $deliveries, $counts (per status), $partners,
 * $missing_count (Ready_for_dispatch orders with no delivery row),
 * $filters, $statuses, paging.
 */
require __DIR__ . '/../partials/badges.php';

// Link that picks one status and keeps the other filters.
$statusLink = function (string $status) use ($filters): string {
    $query = array_filter([
        'status'     => $status,
        'partner_id' => $filters['partner_id'],
        'date_from'  => $filters['date_from'],
        'date_to'    => $filters['date_to'],
    ], fn($value) => $value !== '');
    return url('/admin/deliveries') . ($query ? '?' . http_build_query($query) : '');
};
$waiting = $counts[Status::DELIVERY_PENDING] + $counts[Status::DELIVERY_FAILED];
require __DIR__ . '/../partials/layout_top.php';
?>

<div class="page-head">
    <div>
        <h1>Deliveries</h1>
        <p>Assign Delivery Partners and follow each delivery. Status changes after assignment are made by the partner.</p>
    </div>
    <div class="page-head-actions">
        <a class="btn btn-primary" href="<?= url('/admin/deliveries/create') ?>"><i data-lucide="user-plus"></i> Assign Deliveries</a>
    </div>
</div>

<?php if ($waiting > 0 || $missing_count > 0): ?>
<div class="callout-warn">
    <i data-lucide="alert-triangle"></i>
    <div>
        <?php if ($waiting > 0): ?>
            <b><?= (int) $waiting ?></b> <?= $waiting === 1 ? 'delivery is' : 'deliveries are' ?> waiting for a Delivery Partner (Pending or Failed).
        <?php endif; ?>
        <?php if ($missing_count > 0): ?>
            <b><?= (int) $missing_count ?></b> ready <?= $missing_count === 1 ? 'order needs' : 'orders need' ?> a delivery record.
        <?php endif; ?>
        <a href="<?= url('/admin/deliveries/create') ?>">Go to Assign</a>
    </div>
</div>
<?php endif; ?>

<div class="panel">
    <div class="status-chips">
        <a class="chip<?= $filters['status'] === '' ? ' active' : '' ?>" href="<?= e($statusLink('')) ?>">
            All <b><?= (int) array_sum($counts) ?></b>
        </a>
        <?php // Active = a partner holds it now: Assigned, Accepted or In transit. ?>
        <a class="chip<?= $filters['status'] === AdminDelivery::FILTER_ACTIVE ? ' active' : '' ?>" href="<?= e($statusLink(AdminDelivery::FILTER_ACTIVE)) ?>">
            Active <b><?= (int) $active_count ?></b>
        </a>
        <?php foreach ($statuses as $status): ?>
            <a class="chip<?= $filters['status'] === $status ? ' active' : '' ?>" href="<?= e($statusLink($status)) ?>">
                <?= e($statusText($status)) ?> <b><?= (int) $counts[$status] ?></b>
            </a>
        <?php endforeach; ?>
    </div>

    <form class="filter-bar filter-form" method="get" action="<?= url('/admin/deliveries') ?>">
        <select name="status" aria-label="Status">
            <option value="">All statuses</option>
            <option value="<?= e(AdminDelivery::FILTER_ACTIVE) ?>" <?= $filters['status'] === AdminDelivery::FILTER_ACTIVE ? 'selected' : '' ?>>Active (with a partner)</option>
            <?php foreach ($statuses as $status): ?>
                <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e($statusText($status)) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="partner_id" aria-label="Delivery Partner">
            <option value="">All partners</option>
            <?php foreach ($partners as $partner): ?>
                <option value="<?= (int) $partner['user_id'] ?>" <?= (string) $filters['partner_id'] === (string) $partner['user_id'] ? 'selected' : '' ?>>
                    <?= e($partner['full_name'] . ($partner['status'] !== Status::USER_ACTIVE ? ' (' . $partner['status'] . ')' : '')) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <input type="date" name="date_from" value="<?= e($filters['date_from']) ?>" aria-label="From date">
        <input type="date" name="date_to" value="<?= e($filters['date_to']) ?>" aria-label="To date">
        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
        <a class="link-clear" href="<?= url('/admin/deliveries') ?>">Clear</a>
    </form>

    <div class="ui-table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Order Ref</th>
                <th>Customer</th>
                <th>Address</th>
                <th>Delivery Partner</th>
                <th>Status</th>
                <th>Dates</th>
                <th>View</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($deliveries)): ?>
            <tr><td colspan="7" class="empty-row">No deliveries match these filters.</td></tr>
            <?php endif; ?>

            <?php foreach ($deliveries as $delivery): ?>
            <tr>
                <td><a class="order-ref" href="<?= url('/admin/orders/detail?id=' . (int) $delivery['order_id']) ?>"><?= e($delivery['order_reference']) ?></a></td>
                <td><?= e($delivery['customer_name']) ?><div class="u-sub">NIC <?= e(masked_nic($delivery['customer_nic'] ?? null)) ?></div></td>
                <td class="addr"><?= e($delivery['delivery_address'] ?? '-') ?></td>
                <td><?= $delivery['partner_name'] ? e($delivery['partner_name']) : '<span class="u-sub">Not assigned</span>' ?></td>
                <td><span class="badge <?= $deliveryBadge[$delivery['status']] ?? 'badge-gray' ?>"><?= e($statusText($delivery['status'])) ?></span></td>
                <td class="nowrap">
                    <div class="u-sub">Created <?= e(dt($delivery['created_at'], 'M d, Y')) ?></div>
                    <?php if ($delivery['assigned_at']): ?><div class="u-sub">Assigned <?= e(dt($delivery['assigned_at'], 'M d, g:i a')) ?></div><?php endif; ?>
                    <?php if ($delivery['delivered_at']): ?><div class="u-sub">Delivered <?= e(dt($delivery['delivered_at'], 'M d, g:i a')) ?></div><?php endif; ?>
                </td>
                <td>
                    <div class="row-actions">
                        <a href="<?= url('/admin/deliveries/detail?id=' . (int) $delivery['delivery_id']) ?>" title="View delivery"><i data-lucide="eye"></i></a>
                        <?php if (in_array($delivery['status'], AdminDelivery::ASSIGNABLE_STATUSES, true)): ?>
                            <a class="ok" href="<?= url('/admin/deliveries/create?delivery_id=' . (int) $delivery['delivery_id']) ?>" title="Assign or re-assign a Delivery Partner"><i data-lucide="user-plus"></i></a>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <?php
    $shown   = count($deliveries);
    $label   = 'deliveries';
    $baseUrl = url('/admin/deliveries');
    require __DIR__ . '/../partials/pagination.php';
    ?>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
