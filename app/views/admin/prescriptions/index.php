<?php
/**
 * Prescriptions (view only). Variables: $prescriptions (one page), $counts
 * (per status), $filters (status, q), paging. There are no write controls
 * on this screen: only the Pharmacist approves or rejects.
 */
require __DIR__ . '/../partials/badges.php';

// Link with one status picked, keeping the search.
$statusLink = function (string $status) use ($filters): string {
    $query = array_filter(['status' => $status, 'q' => $filters['q']], fn($value) => $value !== '');
    return url('/admin/prescriptions') . ($query ? '?' . http_build_query($query) : '');
};
require __DIR__ . '/../partials/layout_top.php';
?>

<div class="page-head">
    <div>
        <h1>Prescriptions</h1>
        <p>View uploaded prescriptions and the Pharmacist's decisions. Only the Pharmacist approves or rejects them.</p>
    </div>
</div>

<div class="panel">
    <!-- Count per status. Each chip is a link that filters the list. -->
    <div class="status-chips">
        <a class="chip<?= $filters['status'] === '' ? ' active' : '' ?>" href="<?= e($statusLink('')) ?>">
            All <b><?= (int) array_sum($counts) ?></b>
        </a>
        <?php foreach (Status::RX_STATUSES as $status): ?>
            <a class="chip<?= $filters['status'] === $status ? ' active' : '' ?>" href="<?= e($statusLink($status)) ?>">
                <?= e($status) ?> <b><?= (int) $counts[$status] ?></b>
            </a>
        <?php endforeach; ?>
    </div>

    <form class="filter-bar filter-form" method="get" action="<?= url('/admin/prescriptions') ?>">
        <select name="status" aria-label="Status">
            <option value="">All statuses</option>
            <?php foreach (Status::RX_STATUSES as $status): ?>
                <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e($status) ?></option>
            <?php endforeach; ?>
        </select>
        <input type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="Customer name or prescription id (e.g. RX-12)">
        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
        <a class="link-clear" href="<?= url('/admin/prescriptions') ?>">Clear</a>
    </form>

    <div class="ui-table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Prescription</th>
                <th>Customer</th>
                <th>Items</th>
                <th>Status</th>
                <th>Uploaded</th>
                <th>Valid until</th>
                <th>View</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($prescriptions)): ?>
            <tr><td colspan="7" class="empty-row">No prescriptions match these filters.</td></tr>
            <?php endif; ?>

            <?php foreach ($prescriptions as $rx): ?>
            <tr>
                <td><span class="rx-ref">RX-<?= (int) $rx['prescription_id'] ?></span></td>
                <td>
                    <div class="u-name"><?= e($rx['customer_name']) ?></div>
                    <div class="u-sub">NIC <?= e(masked_nic($rx['customer_nic'] ?? null)) ?></div>
                    <?php if ($rx['member_name'] !== null && $rx['member_relationship'] !== Status::RELATIONSHIP_SELF): ?>
                        <div class="u-sub">for <?= e($rx['member_name'] . ' (' . $rx['member_relationship'] . ')') ?></div>
                    <?php endif; ?>
                </td>
                <td><?= (int) $rx['item_count'] ?></td>
                <td><span class="badge <?= $rxBadge[$rx['status']] ?? 'badge-gray' ?>"><?= e($rx['status']) ?></span></td>
                <td class="nowrap"><?= e(dt($rx['uploaded_at'], 'M d, Y g:i a')) ?></td>
                <td class="nowrap"><?= e(dt($rx['valid_until'], 'M d, Y g:i a')) ?></td>
                <td>
                    <div class="row-actions">
                        <a href="<?= url('/admin/prescriptions/show?id=' . (int) $rx['prescription_id']) ?>" title="View prescription"><i data-lucide="eye"></i></a>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <?php
    $shown   = count($prescriptions);
    $label   = 'prescriptions';
    $baseUrl = url('/admin/prescriptions');
    require __DIR__ . '/../partials/pagination.php';
    ?>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
