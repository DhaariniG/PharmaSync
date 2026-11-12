<?php
/*
 * Review one prescription. Expects: $prescription, $flags (patient's
 * allergies / conditions), $items, $interactions, $pickerMedicines
 * (every Active medicine, for the "add" picker), $validHours.
 * Everything is editable only while the prescription is Pending.
 */
$p         = $prescription;
$id        = (int) $p['prescription_id'];
$isPending = $p['status'] === Status::RX_PENDING;
$fileUrl   = url('/pharmacist/prescriptions/' . $id . '/file');
$allergies = array_filter($flags, fn($f) => $f['type'] === Status::FLAG_ALLERGY);
$conditions = array_filter($flags, fn($f) => $f['type'] === Status::FLAG_CONDITION);
?>
<div class="top-navbar">
    <a href="<?= e(url('/pharmacist/prescriptions')) ?>" class="btn-back"><i data-lucide="arrow-left"></i> Back to queue</a>
    <span class="badge-status rx-status-<?= e(strtolower($p['status'])) ?>"><?= e($p['status']) ?></span>
</div>

<div class="review-grid">

    <!-- Left: the prescription itself -->
    <div class="card document-viewer-card">
        <div class="card-header">
            <h3>Prescription #RX-<?= $id ?></h3>
            <span class="card-footer-info">Uploaded <?= e(dt($p['uploaded_at'])) ?></span>
        </div>
        <div class="document-body">
            <?php if (PrescriptionFile::isPdf((string) $p['image_path'])): ?>
                <p class="rx-muted">This prescription is a PDF.</p>
            <?php else: ?>
                <img src="<?= e($fileUrl) ?>" alt="Prescription #RX-<?= $id ?>" class="rx-image">
            <?php endif; ?>
        </div>
        <div class="card-header">
            <a href="<?= e($fileUrl) ?>" target="_blank" rel="noopener" class="rx-link">Open the file in a new tab</a>
        </div>
    </div>

    <!-- Right: patient, items, decision -->
    <div class="details-column">

        <?php if ($interactions): ?>
            <div class="rx-alert rx-alert-danger">
                <strong>Drug interaction warning</strong>
                <?php foreach ($interactions as $x): ?>
                    <div class="rx-alert-line">
                        <span class="tag tag-red"><?= e($x['severity']) ?></span>
                        <?= e($x['medicine1'] . ' + ' . $x['medicine2']) ?>: <?= e($x['description'] ?? '') ?>
                    </div>
                <?php endforeach; ?>
                <?php if ($isPending): ?>
                    <div class="rx-alert-hint">Remove or substitute an item, or write an override justification below before approving.</div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Patient -->
        <div class="card detail-card">
            <div class="panel-title"><i data-lucide="user"></i> Patient</div>
            <div class="info-grid">
                <div>
                    <label>For</label>
                    <div class="info-value"><?= e(PharmacistPrescription::patientLabel($p)) ?></div>
                </div>
                <div>
                    <label>Customer contact</label>
                    <div class="info-value"><?= e($p['customer_phone']) ?></div>
                </div>
                <div>
                    <label>Customer NIC</label>
                    <div class="info-value"><?= e(masked_nic($p['customer_nic'] ?? null)) ?></div>
                </div>
            </div>
            <?php if (!empty($p['customer_notes'])): ?>
                <div class="info-single">
                    <label>Customer's note</label>
                    <div class="info-value"><?= e($p['customer_notes']) ?></div>
                </div>
            <?php endif; ?>
            <div class="info-single">
                <label>Allergies</label>
                <div class="allergy-tags">
                    <?php foreach ($allergies as $f): ?><span class="tag tag-red"><?= e($f['value']) ?></span><?php endforeach; ?>
                    <?php if (!$allergies): ?><span class="rx-muted">None recorded</span><?php endif; ?>
                </div>
            </div>
            <div class="info-single">
                <label>Conditions</label>
                <div class="allergy-tags">
                    <?php foreach ($conditions as $f): ?><span class="tag rx-tag-grey"><?= e($f['value']) ?></span><?php endforeach; ?>
                    <?php if (!$conditions): ?><span class="rx-muted">None recorded</span><?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Decision already made: read only -->
        <?php if (!$isPending): ?>
            <div class="card detail-card">
                <div class="panel-title"><i data-lucide="clipboard-check"></i> Decision</div>
                <div class="info-single"><label>Status</label><div class="info-value"><?= e($p['status']) ?></div></div>
                <div class="info-single"><label>Reviewed by</label><div class="info-value"><?= e($p['pharmacist_name'] ?? '—') ?>, <?= e(dt($p['reviewed_at'])) ?></div></div>
                <?php if ($p['valid_until'] !== null): ?>
                    <div class="info-single"><label>Valid until</label><div class="info-value"><?= e(dt($p['valid_until'])) ?></div></div>
                <?php endif; ?>
                <div class="info-single"><label><?= $p['status'] === Status::RX_REJECTED ? 'Reason' : 'Notes' ?></label><div class="info-value"><?= nl2br(e($p['pharmacist_notes'] ?? '—')) ?></div></div>
            </div>
        <?php endif; ?>

        <!-- Items -->
        <div class="card detail-card">
            <div class="panel-title"><i data-lucide="pill"></i> Prescribed medicines</div>
            <?php if (empty($items)): ?>
                <p class="rx-muted">No medicines added yet.<?= $isPending ? ' Choose below and add what the doctor prescribed.' : '' ?></p>
            <?php else: ?>
                <div class="ui-table-wrap">
                <table class="rx-items">
                    <thead><tr><th>Medicine</th><th>Qty</th><th>Stock</th><th>Status</th><?php if ($isPending): ?><th></th><?php endif; ?></tr></thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                            <?php $short = (int) $item['stock'] < (int) $item['prescribed_quantity']; ?>
                            <tr>
                                <td>
                                    <strong><?= e($item['medicine_name']) ?></strong>
                                    <?php if ($item['prescribed_dosage'] !== null): ?><div class="rx-muted"><?= e($item['prescribed_dosage']) ?></div><?php endif; ?>
                                    <?php if ($item['substitute_name'] !== null): ?>
                                        <div class="rx-sub">Substitute: <?= e($item['substitute_name']) ?> (stock <?= (int) $item['substitute_stock'] ?>)</div>
                                    <?php endif; ?>
                                </td>
                                <td><?= (int) $item['prescribed_quantity'] ?></td>
                                <td class="<?= $short ? 'rx-stock-low' : 'rx-stock-ok' ?>"><?= (int) $item['stock'] ?></td>
                                <td><span class="rx-item-status"><?= e(str_replace('_', ' ', $item['fulfillment_status'])) ?></span></td>
                                <?php if ($isPending): ?>
                                    <td class="rx-item-actions">
                                        <?php if ($item['substitute_medicine_id'] !== null): ?>
                                            <form method="POST" action="<?= e(url('/pharmacist/prescriptions/' . $id . '/items/' . (int) $item['prescription_item_id'] . '/clear-substitute')) ?>">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="rx-link-btn">Undo substitute</button>
                                            </form>
                                        <?php elseif ($short): ?>
                                            <a href="<?= e(url('/pharmacist/prescriptions/' . $id . '/items/' . (int) $item['prescription_item_id'] . '/substitute')) ?>" class="rx-link-btn">Substitute</a>
                                        <?php endif; ?>
                                        <form method="POST" action="<?= e(url('/pharmacist/prescriptions/' . $id . '/items/' . (int) $item['prescription_item_id'] . '/remove')) ?>">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="rx-link-btn rx-danger">Remove</button>
                                        </form>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($isPending): ?>
            <!-- Add a medicine: choose it from the picker, then quantity and dosage -->
            <div class="card detail-card">
                <div class="panel-title"><i data-lucide="pill"></i> Add a prescribed medicine</div>
                <form method="POST" action="<?= e(url('/pharmacist/prescriptions/' . $id . '/items')) ?>" class="rx-result">
                    <?= csrf_field() ?>
                    <div class="rx-picker">
                        <input type="text" data-medicine-picker placeholder="Click to see all, or type a name or strength" aria-label="Medicine">
                        <input type="hidden" name="medicine_id" value="">
                        <ul class="rx-picker-list" hidden></ul>
                        <p class="rx-picker-error" hidden></p>
                    </div>
                    <input type="number" name="quantity" min="1" max="<?= (int) PharmacistPrescription::MAX_QUANTITY ?>" value="1" required aria-label="Quantity">
                    <input type="text" name="dosage" maxlength="<?= (int) PharmacistPrescription::DOSAGE_MAX ?>" placeholder="Dosage, e.g. 1 tablet twice a day" aria-label="Dosage">
                    <input type="text" name="instructions" maxlength="<?= (int) PharmacistPrescription::NOTES_MAX ?>" placeholder="Instructions (optional)" aria-label="Instructions">
                    <button type="submit" class="btn btn-approve rx-btn-small">Add</button>
                </form>
                <?php // The JSON flags escape < > & and quotes, so a name cannot break out of this tag. ?>
                <script type="application/json" id="medicinePickerData"><?= json_encode($pickerMedicines, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
                <script src="<?= e(asset('assets/js/medicine-picker.js')) ?>"></script>
            </div>

            <!-- Decision -->
            <div class="card detail-card actions-card">
                <div class="panel-title"><i data-lucide="check-circle"></i> Approve</div>
                <form method="POST" action="<?= e(url('/pharmacist/prescriptions/' . $id . '/approve')) ?>">
                    <?= csrf_field() ?>
                    <div class="textarea-container">
                        <textarea name="pharmacist_notes" maxlength="<?= (int) PharmacistPrescription::NOTES_MAX ?>" placeholder="Notes for the customer (optional)"></textarea>
                    </div>
                    <?php if ($interactions): ?>
                        <div class="textarea-container rx-override">
                            <label for="override">Interaction override justification (required to approve with the warning above)</label>
                            <textarea name="override" id="override" maxlength="<?= (int) PharmacistPrescription::NOTES_MAX ?>" placeholder="Why it is safe to dispense together"></textarea>
                        </div>
                    <?php endif; ?>
                    <p class="notes-hint">Valid for <?= (int) $validHours ?> hours after approval. Out-of-stock items without a substitute are saved as Awaiting restock.</p>
                    <button type="submit" class="btn btn-approve"><i data-lucide="check"></i> Approve prescription</button>
                </form>

                <div class="rx-divider"></div>

                <div class="panel-title"><i data-lucide="x-circle"></i> Reject</div>
                <form method="POST" action="<?= e(url('/pharmacist/prescriptions/' . $id . '/reject')) ?>">
                    <?= csrf_field() ?>
                    <div class="textarea-container">
                        <textarea name="reason" maxlength="<?= (int) PharmacistPrescription::NOTES_MAX ?>" placeholder="Reason (required), e.g. the image is not readable"></textarea>
                    </div>
                    <button type="submit" class="btn btn-reject"><i data-lucide="x"></i> Reject prescription</button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</div>
