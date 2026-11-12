<?php
/**
 * Prescription detail (view only). Variables: $prescription, $items,
 * $file_url, $is_pdf. No approve, reject or edit controls on this screen.
 */
require __DIR__ . '/../partials/badges.php';
$rx = $prescription;
$forMember = $rx['member_name'] !== null && $rx['member_relationship'] !== Status::RELATIONSHIP_SELF;
require __DIR__ . '/../partials/layout_top.php';
?>

<a class="back-link" href="<?= url('/admin/prescriptions') ?>"><i data-lucide="arrow-left"></i> Back to Prescriptions</a>

<div class="page-head">
    <div>
        <h1>Prescription RX-<?= (int) $rx['prescription_id'] ?></h1>
        <p>Uploaded <?= e(dt($rx['uploaded_at'], 'M d, Y g:i a')) ?></p>
    </div>
    <span class="badge <?= $rxBadge[$rx['status']] ?? 'badge-gray' ?> badge-lg"><?= e($rx['status']) ?></span>
</div>

<div class="detail-grid">
    <div>
        <section class="panel">
            <div class="panel-header"><h2><i data-lucide="file-image"></i> Prescription file</h2></div>
            <div class="detail-section rx-file">
                <?php if ($is_pdf): ?>
                    <p class="muted-note">This prescription is a PDF.</p>
                <?php else: ?>
                    <img src="<?= e($file_url) ?>" alt="Prescription RX-<?= (int) $rx['prescription_id'] ?>" class="rx-image">
                <?php endif; ?>
                <a class="panel-footer-link" href="<?= e($file_url) ?>" target="_blank" rel="noopener">Open the file in a new tab</a>
            </div>
        </section>

        <section class="panel section-gap">
            <div class="panel-header"><h2><i data-lucide="pill"></i> Items</h2></div>
            <div class="ui-table-wrap">
            <table class="data-table">
                <thead>
                    <tr><th>Medicine</th><th>Qty</th><th>Dosage</th><th>Instructions</th><th>Status</th></tr>
                </thead>
                <tbody>
                    <?php if (empty($items)): ?>
                    <tr><td colspan="5" class="empty-row">No medicines have been listed on this prescription yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($items as $item): ?>
                    <tr>
                        <td>
                            <div class="u-name"><?= e($item['medicine_name']) ?></div>
                            <?php if ($item['substitute_name']): ?>
                                <div class="u-sub">Substitute: <?= e($item['substitute_name']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?= (int) $item['prescribed_quantity'] ?></td>
                        <td><?= e($item['prescribed_dosage'] ?? '-') ?></td>
                        <td><?= e($item['instructions'] ?? '-') ?></td>
                        <td><?= e($statusText($item['fulfillment_status'])) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </section>
    </div>

    <aside>
        <section class="panel">
            <div class="panel-header"><h2><i data-lucide="user"></i> Customer</h2></div>
            <div class="detail-section">
                <div class="detail-row"><span class="k">Name</span><span class="v"><?= e($rx['customer_name']) ?></span></div>
                <div class="detail-row"><span class="k">NIC</span><span class="v"><?= e(masked_nic($rx['customer_nic'] ?? null)) ?></span></div>
                <div class="detail-row"><span class="k">Email</span><span class="v"><?= e($rx['customer_email'] ?: 'Not provided') ?></span></div>
                <div class="detail-row"><span class="k">Phone</span><span class="v"><?= e($rx['customer_phone'] ?? '-') ?></span></div>
                <div class="detail-row">
                    <span class="k">For</span>
                    <span class="v"><?= $forMember ? e($rx['member_name'] . ' (' . $rx['member_relationship'] . ')') : 'The account holder' ?></span>
                </div>
                <div class="detail-row"><span class="k">Customer note</span><span class="v"><?= e($rx['customer_notes'] ?: '-') ?></span></div>
            </div>
        </section>

        <section class="panel section-gap">
            <div class="panel-header"><h2><i data-lucide="clipboard-check"></i> Review</h2></div>
            <div class="detail-section">
                <div class="detail-row"><span class="k">Status</span><span class="v"><?= e($rx['status']) ?></span></div>
                <div class="detail-row"><span class="k">Pharmacist</span><span class="v"><?= e($rx['pharmacist_name'] ?? 'Not reviewed yet') ?></span></div>
                <div class="detail-row"><span class="k">Reviewed</span><span class="v"><?= e(dt($rx['reviewed_at'], 'M d, Y g:i a')) ?></span></div>
                <div class="detail-row"><span class="k">Valid until</span><span class="v"><?= e(dt($rx['valid_until'], 'M d, Y g:i a')) ?></span></div>
                <div class="detail-row"><span class="k">Review note</span><span class="v"><?= e($rx['pharmacist_notes'] ?: '-') ?></span></div>
            </div>
        </section>
    </aside>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
