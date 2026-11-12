<?php
/*
 * The pharmacist's own profile. Expects: $account (users row), $license.
 * Name, email and phone are saved through the shared User model; the
 * licence number is read only (set by the Admin).
 */
?>
<div class="st-grid">
    <div class="st-card">
        <h3>Personal information</h3>
        <form method="POST" action="<?= e(url('/pharmacist/settings/profile')) ?>">
            <?= csrf_field() ?>
            <label for="stName">Full name</label>
            <input type="text" id="stName" name="full_name" maxlength="<?= (int) User::MAX_LENGTHS['full_name'] ?>" value="<?= e($account['full_name'] ?? '') ?>" required>
            <label>NIC (your login ID, set by the Admin)</label>
            <div class="st-readonly"><?= e($account['nic'] ?? '-') ?></div>
            <label for="stEmail">Email (optional)</label>
            <input type="email" id="stEmail" name="email" maxlength="<?= (int) User::MAX_LENGTHS['email'] ?>" value="<?= e($account['email'] ?? '') ?>">
            <label for="stPhone">Mobile</label>
            <input type="tel" id="stPhone" name="phone" maxlength="<?= (int) User::MAX_LENGTHS['phone'] ?>" value="<?= e($account['phone'] ?? '') ?>" required>
            <label for="stProfilePw">Current password (only to change the mobile)</label>
            <input type="password" id="stProfilePw" name="current_password" autocomplete="current-password">
            <label>Licence number (set by the Admin)</label>
            <div class="st-readonly"><?= e($license ?? 'Not recorded') ?></div>
            <button type="submit" class="st-btn">Save changes</button>
        </form>
    </div>

    <div class="st-card">
        <h3>Change password</h3>
        <form method="POST" action="<?= e(url('/pharmacist/settings/password')) ?>">
            <?= csrf_field() ?>
            <label for="stCur">Current password</label>
            <input type="password" id="stCur" name="current_password" autocomplete="current-password" required>
            <label for="stNew">New password (at least 8 characters)</label>
            <input type="password" id="stNew" name="new_password" autocomplete="new-password" minlength="8" required>
            <label for="stConf">Confirm new password</label>
            <input type="password" id="stConf" name="confirm_password" autocomplete="new-password" minlength="8" required>
            <button type="submit" class="st-btn">Change password</button>
        </form>
    </div>
</div>
