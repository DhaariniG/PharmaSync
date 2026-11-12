<?php
/**
 * My Profile (the signed-in Admin). Variables: $profile (form values),
 * $account (users row), $profile_errors, $password_errors.
 * Role and status are shown but cannot be changed here.
 */
require __DIR__ . '/../partials/layout_top.php';
?>

<div class="page-head">
    <div>
        <h1>My Profile</h1>
        <p>Your own name, contact details and password.</p>
    </div>
</div>

<div class="detail-grid">
    <div>
        <form class="panel" method="post" action="<?= url('/admin/profile') ?>" novalidate>
            <?= csrf_field() ?>
            <div class="panel-header"><h2><i data-lucide="user"></i> Account details</h2></div>
            <div class="form-panel form-grid">
                <div class="form-group full">
                    <label for="full_name">Full name</label>
                    <input id="full_name" type="text" name="full_name" value="<?= e($profile['full_name']) ?>" maxlength="150" required>
                    <?php if (isset($profile_errors['full_name'])): ?><span class="field-error"><?= e($profile_errors['full_name']) ?></span><?php endif; ?>
                </div>
                <div class="form-group">
                    <label>NIC</label>
                    <input type="text" value="<?= e($account['nic'] ?? '') ?>" disabled>
                    <span class="hint">Your login ID. A NIC is corrected on the Accounts screen.</span>
                </div>
                <div class="form-group">
                    <label for="email">Email <span class="hint">(optional)</span></label>
                    <input id="email" type="email" name="email" value="<?= e($profile['email']) ?>" maxlength="150">
                    <?php if (isset($profile_errors['email'])): ?><span class="field-error"><?= e($profile_errors['email']) ?></span><?php endif; ?>
                </div>
                <div class="form-group">
                    <label for="phone">Mobile</label>
                    <input id="phone" type="text" name="phone" value="<?= e($profile['phone']) ?>" maxlength="20" required>
                    <?php if (isset($profile_errors['phone'])): ?><span class="field-error"><?= e($profile_errors['phone']) ?></span><?php endif; ?>
                </div>
                <div class="form-group">
                    <label for="profile_current_password">Current password <span class="hint">(only to change the mobile)</span></label>
                    <input id="profile_current_password" type="password" name="current_password" autocomplete="current-password">
                    <?php if (isset($profile_errors['current_password'])): ?><span class="field-error"><?= e($profile_errors['current_password']) ?></span><?php endif; ?>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><i data-lucide="save"></i> Save Details</button>
            </div>
        </form>

        <form class="panel section-gap" method="post" action="<?= url('/admin/profile/password') ?>" novalidate>
            <?= csrf_field() ?>
            <div class="panel-header"><h2><i data-lucide="lock"></i> Change password</h2></div>
            <div class="form-panel form-grid">
                <div class="form-group full">
                    <label for="current_password">Current password</label>
                    <input id="current_password" type="password" name="current_password" autocomplete="current-password" required>
                    <?php if (isset($password_errors['current_password'])): ?><span class="field-error"><?= e($password_errors['current_password']) ?></span><?php endif; ?>
                </div>
                <div class="form-group">
                    <label for="new_password">New password <span class="hint">at least 8 characters</span></label>
                    <input id="new_password" type="password" name="new_password" autocomplete="new-password" minlength="8" required>
                    <?php if (isset($password_errors['new_password'])): ?><span class="field-error"><?= e($password_errors['new_password']) ?></span><?php endif; ?>
                </div>
                <div class="form-group">
                    <label for="confirm_password">Repeat new password</label>
                    <input id="confirm_password" type="password" name="confirm_password" autocomplete="new-password" required>
                    <?php if (isset($password_errors['confirm_password'])): ?><span class="field-error"><?= e($password_errors['confirm_password']) ?></span><?php endif; ?>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><i data-lucide="key-round"></i> Change Password</button>
            </div>
        </form>
    </div>

    <aside class="panel">
        <div class="panel-header"><h2><i data-lucide="shield-check"></i> Account</h2></div>
        <div class="detail-section">
            <div class="detail-row"><span class="k">Role</span><span class="v">Administrator</span></div>
            <div class="detail-row"><span class="k">Status</span><span class="v"><?= e($account['status']) ?></span></div>
            <div class="detail-row"><span class="k">Last login</span><span class="v"><?= e(dt($account['last_login'], 'M d, Y g:i a')) ?></span></div>
            <div class="detail-row"><span class="k">Member since</span><span class="v"><?= e(dt($account['created_at'], 'M d, Y')) ?></span></div>
        </div>
        <p class="readonly-note">Your role and status cannot be changed here. Another Admin manages them under Accounts.</p>
    </aside>
</div>

<?php require __DIR__ . '/../partials/layout_bottom.php'; ?>
