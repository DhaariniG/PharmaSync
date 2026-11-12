<?php
/**
 * Edit my profile (name, email, phone) and change my password.
 * Variables: $account (users row).
 */
?>
<a class="back-link" href="<?= e(url('/deliveryPartner/profile')) ?>">
  <svg viewBox="0 0 24 24"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
  Back to Profile
</a>

<div class="page-header-row">
  <div>
    <h2 class="page-heading">Edit Profile</h2>
    <p class="page-subheading">Your vehicle details are set by the Admin.</p>
  </div>
</div>

<form class="card" method="post" action="<?= e(url('/deliveryPartner/profile')) ?>">
  <?= csrf_field() ?>
  <div class="form-panel form-grid">
    <div class="form-group">
      <label for="full_name">Full Name</label>
      <input type="text" id="full_name" name="full_name" value="<?= e($account['full_name']) ?>" maxlength="<?= (int) User::MAX_LENGTHS['full_name'] ?>" required>
    </div>
    <div class="form-group">
      <label for="nic">NIC (your login ID, set by the Admin)</label>
      <input type="text" id="nic" value="<?= e($account['nic'] ?? '') ?>" disabled>
    </div>
    <div class="form-group">
      <label for="email">Email Address (optional)</label>
      <input type="email" id="email" name="email" value="<?= e($account['email'] ?? '') ?>" maxlength="<?= (int) User::MAX_LENGTHS['email'] ?>">
    </div>
    <div class="form-group">
      <label for="phone">Mobile Number</label>
      <input type="tel" id="phone" name="phone" value="<?= e($account['phone']) ?>" maxlength="<?= (int) User::MAX_LENGTHS['phone'] ?>" required>
    </div>
    <div class="form-group">
      <label for="profile_current_password">Current Password (only to change the mobile)</label>
      <input type="password" id="profile_current_password" name="current_password" autocomplete="current-password">
    </div>
  </div>
  <div class="form-actions">
    <a href="<?= e(url('/deliveryPartner/profile')) ?>" class="btn-outline">Cancel</a>
    <button type="submit" class="btn-primary">Save Changes</button>
  </div>
</form>

<form class="card" method="post" action="<?= e(url('/deliveryPartner/profile/password')) ?>">
  <?= csrf_field() ?>
  <div class="form-panel">
    <span class="card-title">Change Password</span>
  </div>
  <div class="form-panel form-grid">
    <div class="form-group">
      <label for="current_password">Current Password</label>
      <input type="password" id="current_password" name="current_password" required>
    </div>
    <div class="form-group">
      <label for="new_password">New Password (at least 8 characters)</label>
      <input type="password" id="new_password" name="new_password" minlength="8" required>
    </div>
    <div class="form-group">
      <label for="confirm_password">Confirm New Password</label>
      <input type="password" id="confirm_password" name="confirm_password" minlength="8" required>
    </div>
  </div>
  <div class="form-actions">
    <button type="submit" class="btn-primary">Change Password</button>
  </div>
</form>
