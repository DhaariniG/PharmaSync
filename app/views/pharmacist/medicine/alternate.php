<?php
/*
 * Alternative Review: choose a substitute for one prescription item.
 * Expects: $prescription, $item, $options (Active, in-stock medicines
 * with the same generic name). The pharmacist decides (decision 18).
 */
$id      = (int) $prescription['prescription_id'];
$itemId  = (int) $item['prescription_item_id'];
$canEdit = $prescription['status'] === Status::RX_PENDING;
?>
<div class="top-navbar">
    <a href="<?= e(url('/pharmacist/prescriptions/' . $id)) ?>" class="back-link"><i data-lucide="arrow-left"></i> Back to prescription #RX-<?= $id ?></a>
</div>

<div class="info-banner">
    <p>
        <strong><?= e($item['medicine_name']) ?></strong> &times; <?= (int) $item['prescribed_quantity'] ?>
        has <?= (int) $item['stock'] ?> in stock. Generic name: <?= e($item['generic_name'] ?? 'not recorded') ?>.
        Choosing a substitute is the pharmacist's decision; the customer is told in the approval message.
    </p>
</div>

<div class="card master-alternatives-card">
    <div class="card-section-header">
        <h3>In-stock medicines with the same generic name</h3>
    </div>

    <?php if (!$canEdit): ?>
        <p class="alt-empty">This prescription is already <?= e($prescription['status']) ?>, so its items cannot change.</p>
    <?php elseif (empty($options)): ?>
        <p class="alt-empty">No Active medicine with the same generic name is in stock. Leave the item as it is: it will be saved as Awaiting restock when you approve.</p>
    <?php else: ?>
        <form method="POST" action="<?= e(url('/pharmacist/prescriptions/' . $id . '/items/' . $itemId . '/substitute')) ?>">
            <?= csrf_field() ?>
            <div class="rx-picker">
                <input type="text" data-medicine-picker placeholder="Click to see all, or type a name or strength" aria-label="Substitute medicine">
                <input type="hidden" name="substitute_id" value="">
                <ul class="rx-picker-list" hidden></ul>
                <p class="rx-picker-error" hidden></p>
            </div>
            <button type="submit" class="btn btn-approve alt-submit"><i data-lucide="check"></i> Use this substitute</button>
        </form>
        <?php // Only the allowed substitutes: same generic name, Active, in stock. ?>
        <script type="application/json" id="medicinePickerData"><?= json_encode($options, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
        <script src="<?= e(asset('assets/js/medicine-picker.js')) ?>"></script>
    <?php endif; ?>
</div>
