<?php
/**
 * Orders (monitor only). Variables: $orders (online tab), $counter_sales
 * (counter tab), $counts (per status), $filters, $statuses, $methods, paging.
 * There are no write controls on this screen.
 */
require __DIR__ . '/../partials/badges.php';
$isCounter = $filters['tab'] === 'counter';

// Link to the online tab with one status picked, keeping the other filters.
$statusLink = function (string $status) use ($filters): string {
    $query = array_filter([
        'status'    => $status,
        'method'    => $filters['method'],
        'date_from' => $filters['date_from'],
        'date_to'   => $filters['date_to'],
        'q'         => $filters['q'],
    ], fn($value) => $value !== '');
    return url('/admin/orders') . ($query ? '?' . http_build_query($query) : '');
};
require __DIR__ . '/../partials/layout_top.php';
?>

<div class="page-head">
    <div>
        <h1>Orders</h1>
        <p>Monitor online orders and counter sales. Orders are handled by the Pharmacist, the Customer and the Delivery Partner.</p>
    </div>
</div>

<div class="panel">
    <div class="tabs">
        <a class="tab<?= !$isCounter ? ' active' : '' ?>" href="<?= url('/admin/orders') ?>">
            Online Orders <span class="tab-count"><?= (int) array_sum($counts) ?></span>
        </a>
        <a class="tab<?= $isCounter ? ' active' : '' ?>" href="<?= url('/admin/orders?tab=counter') ?>">
            Counter Sales
        </a>
    </div>

<?php if (!$isCounter): ?>
    <!-- Count per status. Each chip is a link that filters the list. -->
    <div class="status-chips">
        <a class="chip<?= $filters['status'] === '' ? ' active' : '' ?>" href="<?= e($statusLink('')) ?>">
            All <b><?= (int) array_sum($counts) ?></b>
        </a>
        <?php foreach ($statuses as $status): ?>
            <a class="chip<?= $filters['status'] === $status ? ' active' : '' ?>" href="<?= e($statusLink($status)) ?>">
                <?= e($statusText($status)) ?> <b><?= (int) $counts[$status] ?></b>
            </a>
        <?php endforeach; ?>
    </div>

    <form class="filter-bar filter-form" method="get" action="<?= url('/admin/orders') ?>">
        <select name="status" aria-label="Status">
            <option value="">All statuses</option>
            <?php foreach ($statuses as $status): ?>
                <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e($statusText($status)) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="method" aria-label="Type">
            <option value="">Pickup and delivery</option>
            <?php foreach ($methods as $method): ?>
                <option value="<?= e($method) ?>" <?= $filters['method'] === $method ? 'selected' : '' ?>><?= e($method) ?></option>
            <?php endforeach; ?>
        </select>
        <input type="date" name="date_from" value="<?= e($filters['date_from']) ?>" aria-label="From date">
        <input type="date" name="date_to" value="<?= e($filters['date_to']) ?>" aria-label="To date">
        <input type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="Order ref or customer name">
        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
        <a class="link-clear" href="<?= url('/admin/orders') ?>">Clear</a>
    </form>

    <div class="ui-table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Order Ref</th>
                <th>Customer</th>
                <th>Type</th>
                <th>Total</th>
                <th>Payment</th>
                <th>Status</th>
                <th>Date</th>
                <th>View</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($orders)): ?>
            <tr><td colspan="8" class="empty-row">No orders match these filters.</td></tr>
            <?php endif; ?>

            <?php foreach ($orders as $order): ?>
            <tr>
                <td><span class="order-ref"><?= e($order['order_reference']) ?></span></td>
                <td>
                    <div class="u-name"><?= e($order['customer_name']) ?></div>
                    <div class="u-sub">NIC <?= e(masked_nic($order['customer_nic'] ?? null)) ?></div>
                    <?php if ($order['family_member_name']): ?>
                        <div class="u-sub">for <?= e($order['family_member_name']) ?></div>
                    <?php endif; ?>
                </td>
                <td><?= e($order['delivery_method']) ?><?php if (pickup_label($order) !== null): ?><div class="u-sub"><?= e(pickup_label($order)) ?></div><?php endif; ?></td>
                <td class="nowrap"><?= money($order['total_amount']) ?></td>
                <td>
                    <?php if ($order['payment_status']): ?>
                        <span class="badge <?= $paymentBadge[$order['payment_status']] ?? 'badge-gray' ?>"><?= e($order['payment_status']) ?></span>
                    <?php else: ?>
                        <span class="u-sub">No payment</span>
                    <?php endif; ?>
                </td>
                <td><span class="badge <?= $orderBadge[$order['status']] ?? 'badge-gray' ?>"><?= e($statusText($order['status'])) ?></span></td>
                <td class="nowrap"><?= e(dt($order['created_at'], 'M d, Y')) ?></td>
                <td>
                    <div class="row-actions">
                        <a href="<?= url('/admin/orders/detail?id=' . (int) $order['order_id']) ?>" title="View order"><i data-lucide="eye"></i></a>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <?php
    $shown   = count($orders);
    $label   = 'orders';
    $baseUrl = url('/admin/orders');
    $filters = ['status' => $filters['status'], 'method' => $filters['method'], 'date_from' => $filters['date_from'],
                'date_to' => $filters['date_to'], 'q' => $filters['q']];
    require __DIR__ . '/../partials/pagination.php';
    ?>

<?php else: ?>
    <!-- Counter sales: read only. They are made by the Pharmacist at the POS. -->
    <form class="filter-bar filter-form" method="get" action="<?= url('/admin/orders') ?>">
        <input type="hidden" name="tab" value="counter">
        <input type="date" name="date_from" value="<?= e($filters['date_from']) ?>" aria-label="From date">
        <input type="date" name="date_to" value="<?= e($filters['date_to']) ?>" aria-label="To date">
        <input type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="Customer name">
        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
        <a class="link-clear" href="<?= url('/admin/orders?tab=counter') ?>">Clear</a>
    </form>

    <div class="ui-table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Sale #</th>
                <th>Customer</th>
                <th>Pharmacist</th>
                <th>Items</th>
                <th>Total</th>
                <th>Payment</th>
                <th>Date</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($counter_sales)): ?>
            <tr><td colspan="7" class="empty-row">No counter sales match these filters.</td></tr>
            <?php endif; ?>

            <?php foreach ($counter_sales as $sale): ?>
            <tr>
                <td><span class="order-ref">POS-<?= (int) $sale['order_id'] ?></span></td>
                <td>
                    <div class="u-name"><?= e($sale['customer_label']) ?></div>
                    <?php if ($sale['customer_nic']): ?>
                        <div class="u-sub">NIC <?= e(masked_nic($sale['customer_nic'])) ?></div>
                    <?php endif; ?>
                    <?php if ($sale['customer_name'] && $sale['customer_name'] !== $sale['customer_label'] && $sale['customer_name'] !== PhysicalSale::WALK_IN_LABEL): ?>
                        <div class="u-sub">Name given: <?= e($sale['customer_name']) ?></div>
                    <?php endif; ?>
                    <?php if ($sale['notes']): ?>
                        <div class="u-sub"><?= e(trim($sale['notes'])) ?></div>
                    <?php endif; ?>
                </td>
                <td><?= e($sale['pharmacist_name']) ?></td>
                <td><?= (int) $sale['item_count'] ?></td>
                <td class="nowrap"><?= money($sale['total_amount']) ?></td>
                <td>
                    <?php if ($sale['payment_status']): ?>
                        <span class="badge <?= $paymentBadge[$sale['payment_status']] ?? 'badge-gray' ?>"><?= e($sale['payment_status']) ?></span>
                        <div class="u-sub"><?= e($statusText($sale['payment_method'])) ?></div>
                    <?php else: ?>
                        <span class="u-sub">No payment</span>
                    <?php endif; ?>
                </td>
                <td class="nowrap"><?= e(dt($sale['sale_date'], 'M d, Y g:i a')) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <?php
    $shown   = count($counter_sales);
    $label   = 'counter sales';
    $baseUrl = url('/admin/orders');
    $filters = ['tab' => 'counter', 'date_from' => $filters['date_from'], 'date_to' => $filters['date_to'], 'q' => $filters['q']];
    require __DIR__ . '/../partials/pagination.php';
    ?>
<?php endif; ?>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
