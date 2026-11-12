<?php
/**
 * Create Staff Account. Staff roles only; customers register themselves.
 * The licence number / vehicle fields belong to the role's profile table
 * and are saved in the same transaction as the account.
 *
 * Variables: $old, $errors, $staff_roles, $vehicle_types
 */
$fieldError = function (string $field) use ($errors): string {
    return isset($errors[$field]) ? '<span class="field-error">' . e($errors[$field]) . '</span>' : '';
};
$role = $old['role'] ?? '';
require __DIR__ . '/../partials/layout_top.php';
?>

<a href="<?= url('/admin/accounts') ?>" class="back-link"><i data-lucide="arrow-left"></i> Back to Accounts</a>

<div class="page-head">
    <div>
        <h1>Create Staff Account</h1>
        <p>For pharmacists, inventory managers and delivery partners. Customers create their own accounts.</p>
    </div>
</div>

<form class="panel" method="post" action="<?= url('/admin/accounts/create') ?>" autocomplete="off">
    <?= csrf_field() ?>
    <div class="form-panel">
        <?php if (isset($errors['form'])): ?>
            <div class="form-error"><?= e($errors['form']) ?></div>
        <?php endif; ?>

        <div class="form-grid">
            <div class="form-section-title">Account</div>

            <div class="form-group">
                <label for="full_name">Full Name *</label>
                <input type="text" id="full_name" name="full_name" maxlength="150" value="<?= old('full_name', $old) ?>">
                <?= $fieldError('full_name') ?>
            </div>
            <div class="form-group">
                <label for="role">Role *</label>
                <select id="role" name="role">
                    <option value="">Select a staff role</option>
                    <?php foreach ($staff_roles as $staffRole): ?>
                        <option value="<?= e($staffRole) ?>" <?= $role === $staffRole ? 'selected' : '' ?>><?= e(str_replace('_', ' ', $staffRole)) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $fieldError('role') ?>
            </div>
            <div class="form-group">
                <label for="nic">NIC * <span class="hint">(the login ID; old 9-digit + V/X or new 12-digit)</span></label>
                <input type="text" id="nic" name="nic" maxlength="20" placeholder="e.g. 199123405678 or 912345678V" value="<?= old('nic', $old) ?>">
                <?= $fieldError('nic') ?>
            </div>
            <div class="form-group">
                <label for="phone">Mobile Number *</label>
                <input type="tel" id="phone" name="phone" maxlength="20" placeholder="077 123 4567" value="<?= old('phone', $old) ?>">
                <?= $fieldError('phone') ?>
            </div>
            <div class="form-group">
                <label for="email">Email Address <span class="hint">(optional)</span></label>
                <input type="email" id="email" name="email" maxlength="150" value="<?= old('email', $old) ?>">
                <?= $fieldError('email') ?>
            </div>
            <div class="form-group full">
                <label for="address">Address</label>
                <input type="text" id="address" name="address" maxlength="255" value="<?= old('address', $old) ?>">
                <?= $fieldError('address') ?>
            </div>

            <!-- Only for Pharmacists (pharmacist_profiles) -->
            <div class="form-group full role-fields" data-role="<?= e(Status::ROLE_PHARMACIST) ?>">
                <label for="license_number">Pharmacist Licence Number *</label>
                <input type="text" id="license_number" name="license_number" maxlength="50" value="<?= old('license_number', $old) ?>">
                <?= $fieldError('license_number') ?>
            </div>

            <!-- Only for Delivery Partners (delivery_partner_profiles) -->
            <div class="form-group role-fields" data-role="<?= e(Status::ROLE_DELIVERY_PARTNER) ?>">
                <label for="vehicle_type">Vehicle Type *</label>
                <select id="vehicle_type" name="vehicle_type">
                    <option value="">Select</option>
                    <?php foreach ($vehicle_types as $type): ?>
                        <option value="<?= e($type) ?>" <?= ($old['vehicle_type'] ?? '') === $type ? 'selected' : '' ?>><?= e(str_replace('_', ' ', $type)) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $fieldError('vehicle_type') ?>
            </div>
            <div class="form-group role-fields" data-role="<?= e(Status::ROLE_DELIVERY_PARTNER) ?>">
                <label for="vehicle_number">Vehicle Number *</label>
                <input type="text" id="vehicle_number" name="vehicle_number" maxlength="20" placeholder="WP BAX-1234" value="<?= old('vehicle_number', $old) ?>">
                <?= $fieldError('vehicle_number') ?>
            </div>

            <div class="form-section-title">Temporary password</div>
            <div class="form-group">
                <label for="password">Password * <span class="hint">(at least 8 characters; they must change it at the first login)</span></label>
                <input type="password" id="password" name="password" minlength="8" autocomplete="new-password">
                <?= $fieldError('password') ?>
            </div>
            <div class="form-group">
                <label for="confirm_password">Confirm Password *</label>
                <input type="password" id="confirm_password" name="confirm_password" minlength="8" autocomplete="new-password">
                <?= $fieldError('confirm_password') ?>
            </div>
        </div>
    </div>

    <div class="form-actions">
        <a href="<?= url('/admin/accounts') ?>" class="btn btn-outline">Cancel</a>
        <button type="submit" class="btn btn-primary"><i data-lucide="user-plus"></i> Create Account</button>
    </div>
</form>

<script>
    // Show only the extra fields that belong to the chosen role.
    // (The server checks them again; this only keeps the form tidy.)
    const roleSelect = document.getElementById('role');
    function showRoleFields() {
        document.querySelectorAll('.role-fields').forEach(function (field) {
            field.hidden = field.dataset.role !== roleSelect.value;
        });
    }
    roleSelect.addEventListener('change', showRoleFields);
    showRoleFields();
</script>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
