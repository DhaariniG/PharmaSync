<?php
/**
 * Own profile: two separate forms, so saving one never touches the other.
 *
 * Variables:
 *   $profile         - full_name, email, phone to show
 *   $account         - the users row (for role and last login)
 *   $profile_errors  - messages for the profile form, keyed by field
 *   $password_errors - messages for the password form, keyed by field
 */
$profileError = function (string $field) use ($profile_errors): string {
    return isset($profile_errors[$field]) ? '<p class="field-error">' . e($profile_errors[$field]) . '</p>' : '';
};
$passwordError = function (string $field) use ($password_errors): string {
    return isset($password_errors[$field]) ? '<p class="field-error">' . e($password_errors[$field]) . '</p>' : '';
};

// Initials for the avatar circle, same rule as the topbar.
$words    = preg_split('/\s+/', trim($account['full_name']));
$initials = strtoupper(substr($words[0], 0, 1) . (count($words) > 1 ? substr(end($words), 0, 1) : ''));
?>
<!-- ============ MAIN CONTENT ============ -->
<main class="main-content">

    <div class="content-area">

        <?php require __DIR__ . '/../partials/flash.php'; ?>

        <h1 class="page-title">Profile</h1>
        <p class="page-subtitle">Manage your account information and password.</p>

        <div class="avatar-row">
            <div class="avatar-large"><?= e($initials) ?></div>
            <div class="avatar-row-right">
                <span class="avatar-name"><?= e($account['full_name']) ?></span>
                <span class="avatar-hint">Last login: <?= e(dt($account['last_login'])) ?></span>
            </div>
        </div>

        <!-- Personal Information -->
        <form class="form-card" method="post" action="<?= url('/InventoryManager/profile') ?>">
            <?= csrf_field() ?>
            <div class="card-header">
                <?= icon('id-card', 'material-symbols-outlined') ?>
                <h3>Personal Information</h3>
            </div>
            <div class="form-grid-2col">
                <div class="form-field">
                    <label for="full_name">Full Name</label>
                    <input type="text" id="full_name" name="full_name" maxlength="150"
                           value="<?= old('full_name', $profile) ?>" placeholder="Enter your full name">
                    <?= $profileError('full_name') ?>
                </div>
                <div class="form-field">
                    <label for="email">Email Address (optional)</label>
                    <input type="email" id="email" name="email" maxlength="150"
                           value="<?= old('email', $profile) ?>" placeholder="name@company.com">
                    <?= $profileError('email') ?>
                </div>
                <div class="form-field">
                    <label for="phone">Mobile Number</label>
                    <input type="tel" id="phone" name="phone" maxlength="20"
                           value="<?= old('phone', $profile) ?>" placeholder="077 123 4567">
                    <?= $profileError('phone') ?>
                </div>
                <div class="form-field">
                    <label for="nic">NIC (your login ID, set by the Admin)</label>
                    <div class="field-with-icon">
                        <input type="text" id="nic" value="<?= e($account['nic'] ?? '') ?>" disabled>
                        <?= icon('lock', 'material-symbols-outlined') ?>
                    </div>
                </div>
                <div class="form-field">
                    <label for="profile_current_password">Current Password (only to change the mobile)</label>
                    <input type="password" id="profile_current_password" name="current_password" autocomplete="current-password">
                    <?= $profileError('current_password') ?>
                </div>
                <div class="form-field">
                    <label for="role">Role</label>
                    <div class="field-with-icon">
                        <input type="text" id="role" value="Inventory Manager" disabled>
                        <?= icon('lock', 'material-symbols-outlined') ?>
                    </div>
                </div>
            </div>
            <div class="form-footer">
                <button type="submit" class="btn-save">Save Profile</button>
            </div>
        </form>

        <!-- Change Password -->
        <form class="form-card" method="post" action="<?= url('/InventoryManager/profile/password') ?>" autocomplete="off">
            <?= csrf_field() ?>
            <div class="card-header">
                <?= icon('lock', 'material-symbols-outlined') ?>
                <h3>Change Password</h3>
            </div>
            <div class="form-grid-3col">
                <div class="form-field">
                    <label for="current_password">Current Password</label>
                    <input type="password" id="current_password" name="current_password" autocomplete="current-password">
                    <?= $passwordError('current_password') ?>
                </div>
                <div class="form-field">
                    <label for="new_password">New Password (8+ characters)</label>
                    <input type="password" id="new_password" name="new_password" minlength="8" autocomplete="new-password">
                    <?= $passwordError('new_password') ?>
                </div>
                <div class="form-field">
                    <label for="confirm_password">Confirm New Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" minlength="8" autocomplete="new-password">
                    <?= $passwordError('confirm_password') ?>
                </div>
            </div>
            <div class="form-footer">
                <button type="submit" class="btn-save">Change Password</button>
            </div>
        </form>

    </div>
</main>
