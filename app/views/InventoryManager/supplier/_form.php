<?php
/**
 * The Add / Edit supplier form. create.php and edit.php both include this.
 *
 * Variables it expects:
 *   $supplier    - values to pre-fill
 *   $errors      - validation messages keyed by field name
 *   $statuses    - Active / Inactive
 *   $formAction  - URL the form posts to
 *   $submitLabel - text on the save button
 */
$fieldError = function (string $field) use ($errors): string {
    return isset($errors[$field]) ? '<p class="field-error">' . e($errors[$field]) . '</p>' : '';
};
$currentStatus = $supplier['status'] ?? Status::SUPPLIER_ACTIVE;
?>
<div class="form-card">
    <form method="post" action="<?= e($formAction) ?>">
        <?= csrf_field() ?>
        <div class="form-grid">

            <!-- Left column -->
            <div class="form-column">
                <div class="form-field">
                    <label for="name">Supplier Name</label>
                    <input type="text" id="name" name="name" maxlength="150"
                           placeholder="e.g. Healthline Pharmaceuticals" value="<?= old('name', $supplier) ?>">
                    <?= $fieldError('name') ?>
                </div>

                <div class="form-field">
                    <label for="phone">Phone Number</label>
                    <input type="tel" id="phone" name="phone" maxlength="20"
                           placeholder="+94 11 234 5678" value="<?= old('phone', $supplier) ?>">
                    <?= $fieldError('phone') ?>
                </div>

                <div class="form-field">
                    <label for="email">Email Address (optional)</label>
                    <div class="icon-input-wrap">
                        <?= icon('mail', 'material-symbols-outlined') ?>
                        <input type="email" id="email" name="email" maxlength="150"
                               placeholder="orders@supplier.lk" value="<?= old('email', $supplier) ?>">
                    </div>
                    <?= $fieldError('email') ?>
                </div>

                <div class="form-field">
                    <label>Status</label>
                    <div class="option-group">
                        <?php foreach ($statuses as $status): ?>
                        <label class="option-radio<?= $currentStatus === $status ? ' selected' : '' ?>">
                            <div class="option-left">
                                <?= icon($status === Status::SUPPLIER_ACTIVE ? 'circle-check' : 'x', 'material-symbols-outlined') ?>
                                <span><?= e($status) ?></span>
                            </div>
                            <div class="radio-dot-outer"><div class="radio-dot-inner"></div></div>
                            <input type="radio" name="status" value="<?= e($status) ?>"
                                   <?= $currentStatus === $status ? 'checked' : '' ?> style="display:none;">
                        </label>
                        <?php endforeach; ?>
                    </div>
                    <?= $fieldError('status') ?>
                </div>
            </div>

            <!-- Right column -->
            <div class="form-column">
                <div class="form-field">
                    <label for="address">Address (optional)</label>
                    <textarea id="address" name="address" maxlength="255"
                              placeholder="Enter full office address..."><?= old('address', $supplier) ?></textarea>
                    <?= $fieldError('address') ?>
                </div>
            </div>

        </div>

        <div class="form-footer">
            <a href="<?= url('/InventoryManager/suppliers') ?>" class="btn-cancel">Cancel</a>
            <button type="submit" class="btn-save">
                <?= icon('save', 'material-symbols-outlined', 'font-size:20px;') ?>
                <?= e($submitLabel) ?>
            </button>
        </div>
    </form>
</div>

<script>
    // Same shared "selected" toggle pattern used on Add Medicine and Add Batch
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
