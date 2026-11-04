<?php
/**
 * Stock Correction form for one batch (the pencil on Stock & Batches, and
 * "Dispose" and "Write off" on Expiry Alerts).
 *
 * Append-only: the batch is never deleted and its old quantity is never
 * overwritten without a trace. Saving writes a stock_changes row with the
 * reason, then sets the batch to its new quantity.
 *
 * Variables:
 *   $batch        - the batch, with medicine_name and supplier_name
 *   $old          - values to re-fill after a failed save
 *   $errors       - validation messages keyed by field name ('form' = whole form)
 *   $adjust_types - change_type => label for the "Kind of correction" list
 */
$fieldError = function (string $field) use ($errors): string {
    return isset($errors[$field]) ? '<p class="field-error">' . e($errors[$field]) . '</p>' : '';
};
$direction = $old['direction'] ?? 'remove';
?>
<!-- ============ MAIN CONTENT ============ -->
<main class="main-content">

    <div class="content-area">
        <div class="content-inner">

            <?php require __DIR__ . '/../partials/flash.php'; ?>

            <div class="page-header-row">
                <div>
                    <h1 class="page-title">Correct Stock</h1>
                    <p class="page-subtitle">Batch <?= e($batch['batch_number']) ?> of <?= e($batch['medicine_name']) ?>. Every correction is kept in the stock log.</p>
                </div>
                <a href="<?= url('/InventoryManager/batches') ?>" class="btn-back">
                    <?= icon('arrow-right', 'material-symbols-outlined', 'font-size:20px; transform:rotate(180deg);') ?>
                    Back to Stock &amp; Batches
                </a>
            </div>

            <div class="info-cards">
                <div class="info-card">
                    <div>
                        <h4>Current quantity</h4>
                        <p class="info-value"><?= (int) $batch['quantity'] ?> units</p>
                    </div>
                </div>
                <div class="info-card">
                    <div>
                        <h4>Expiry date</h4>
                        <p class="info-value"><?= e(dt($batch['expiry_date'], 'd/m/Y')) ?></p>
                    </div>
                </div>
                <div class="info-card">
                    <div>
                        <h4>Status</h4>
                        <p class="info-value"><?= e($batch['status']) ?></p>
                    </div>
                </div>
            </div>

            <div class="form-card">
                <?php if (isset($errors['form'])): ?>
                    <div class="form-error"><?= e($errors['form']) ?></div>
                <?php endif; ?>

                <form method="post" action="<?= url('/InventoryManager/batches/' . (int) $batch['batch_id'] . '/adjust') ?>">
                    <?= csrf_field() ?>
                    <div class="form-grid">

                        <div class="form-column">
                            <div class="form-field">
                                <label for="change_type">Kind of correction</label>
                                <div class="select-wrap">
                                    <select id="change_type" name="change_type">
                                        <?php foreach ($adjust_types as $value => $label): ?>
                                            <option value="<?= e($value) ?>" <?= ($old['change_type'] ?? '') === $value ? 'selected' : '' ?>>
                                                <?= e($label) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?= icon('chevron-down', 'material-symbols-outlined') ?>
                                </div>
                                <?= $fieldError('change_type') ?>
                            </div>

                            <div class="form-field">
                                <label>Units are</label>
                                <div class="option-group">
                                    <label class="option-radio<?= $direction === 'remove' ? ' selected' : '' ?>">
                                        <div class="radio-dot-outer"><div class="radio-dot-inner"></div></div>
                                        <span>Removed</span>
                                        <input type="radio" name="direction" value="remove" <?= $direction === 'remove' ? 'checked' : '' ?> style="display:none;">
                                    </label>
                                    <label class="option-radio<?= $direction === 'add' ? ' selected' : '' ?>">
                                        <div class="radio-dot-outer"><div class="radio-dot-inner"></div></div>
                                        <span>Added</span>
                                        <input type="radio" name="direction" value="add" <?= $direction === 'add' ? 'checked' : '' ?> style="display:none;">
                                    </label>
                                </div>
                                <?= $fieldError('direction') ?>
                            </div>

                            <div class="form-field">
                                <label for="amount">Number of units</label>
                                <div class="input-suffix-wrap">
                                    <input type="number" id="amount" name="amount" min="1" step="1"
                                           placeholder="0" value="<?= old('amount', $old) ?>">
                                    <span class="suffix-label">Units</span>
                                </div>
                                <?= $fieldError('amount') ?>
                            </div>
                        </div>

                        <div class="form-column">
                            <div class="form-field">
                                <label for="reason">Reason (required)</label>
                                <textarea id="reason" name="reason" maxlength="500"
                                          placeholder="e.g. Physical count found 5 units fewer than recorded"><?= old('reason', $old) ?></textarea>
                                <p class="field-hint">Saved in the stock log. It cannot be edited later.</p>
                                <?= $fieldError('reason') ?>
                            </div>
                        </div>

                    </div>

                    <div class="form-footer">
                        <a href="<?= url('/InventoryManager/batches') ?>" class="btn-cancel">Cancel</a>
                        <button type="submit" class="btn-save"
                                onclick="return confirm('Save this stock correction? It cannot be undone, only corrected again.');">
                            <?= icon('check', 'material-symbols-outlined', 'font-size:20px;') ?>
                            Save Correction
                        </button>
                    </div>
                </form>
            </div>

        </div>
    </div>
</main>

<script>
    // Highlight the chosen Removed / Added option (same pattern as the other forms).
    document.querySelectorAll('.option-group').forEach(function (group) {
        group.querySelectorAll('input[type="radio"]').forEach(function (radio) {
            radio.addEventListener('change', function () {
                group.querySelectorAll('.option-radio').forEach(function (label) {
                    label.classList.remove('selected');
                });
                radio.closest('.option-radio').classList.add('selected');
            });
        });
    });
</script>
