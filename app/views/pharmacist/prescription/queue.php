<?php
/*
 * Prescription queue. Expects: $queue (one page), $filters (status, q),
 * $page, $pages, $total. Pending first, oldest first.
 */
$pageUrl = function (int $p) use ($filters): string {
    $query = array_filter(['status' => $filters['status'], 'q' => $filters['q'], 'page' => $p > 1 ? $p : null],
        fn($v) => $v !== null && $v !== '');
    return url('/pharmacist/prescriptions') . ($query ? '?' . http_build_query($query) : '');
};
?>
<section class="queue-card">
    <div class="card-title-group">
        <h3>Prescription Queue</h3>
        <span class="queue-count"><?= (int) $total ?> prescription<?= (int) $total === 1 ? '' : 's' ?></span>
    </div>

    <form method="GET" action="<?= e(url('/pharmacist/prescriptions')) ?>" class="queue-filter-form">
        <div class="search-field-wrapper">
            <i data-lucide="search"></i>
            <input type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="Customer or family member name">
        </div>
        <select name="status" aria-label="Status">
            <option value="">All statuses</option>
            <?php foreach (Status::RX_STATUSES as $status): ?>
                <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= e($status) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn-action-review">Filter</button>
        <?php if ($filters['q'] !== '' || $filters['status'] !== ''): ?>
            <a href="<?= e(url('/pharmacist/prescriptions')) ?>" class="queue-clear">Clear</a>
        <?php endif; ?>
    </form>

    <div class="table-responsive">
        <div class="ui-table-wrap">
        <table class="custom-table">
            <thead>
                <tr>
                    <th>Prescription</th>
                    <th>Patient</th>
                    <th>Customer</th>
                    <th>Uploaded</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($queue)): ?>
                    <tr>
                        <td colspan="6" class="queue-empty">No prescriptions match this filter.</td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($queue as $row): ?>
                    <?php $forMember = $row['member_name'] !== null && $row['member_relationship'] !== Status::RELATIONSHIP_SELF; ?>
                    <tr>
                        <td class="rx-code">#RX-<?= (int) $row['prescription_id'] ?></td>
                        <td><?= e($forMember ? $row['member_name'] . ' (' . $row['member_relationship'] . ')' : $row['customer_name']) ?></td>
                        <td><?= e($row['customer_name']) ?> &middot; NIC <?= e(masked_nic($row['customer_nic'] ?? null)) ?></td>
                        <td><?= e(dt($row['uploaded_at'], 'M d, Y h:i A')) ?></td>
                        <td><span class="status-tag <?= e(strtolower($row['status'])) ?>"><?= e($row['status']) ?></span></td>
                        <td>
                            <a href="<?= e(url('/pharmacist/prescriptions/' . (int) $row['prescription_id'])) ?>" class="btn-action-review">
                                <i data-lucide="eye"></i> <?= $row['status'] === Status::RX_PENDING ? 'Review' : 'View' ?>
                            </a>
                        </td>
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
