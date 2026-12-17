<?php
/**
 * My profile (read only). Name, email and phone are changed on Edit
 * Profile; the vehicle details are set by the Admin.
 * Variables: $account (users row), $vehicle (delivery_partner_profiles row or null).
 */
?>
<div class="page-header-row">
  <div class="profile-identity">
    <div class="profile-avatar-lg"><?= e(mb_strtoupper(mb_substr($account['full_name'], 0, 1))) ?></div>
    <div>
      <h2 class="page-heading"><?= e($account['full_name']) ?></h2>
      <p class="page-subheading">Delivery Partner</p>
    </div>
  </div>
  <div class="welcome-actions">
    <a href="<?= e(url('/deliveryPartner/history')) ?>" class="btn-outline">View History</a>
    <a href="<?= e(url('/deliveryPartner/profile/edit')) ?>" class="btn-primary">Edit Profile</a>
  </div>
</div>

<div class="lower-grid profile-grid">
  <div class="card info-card">
    <div class="card-header"><span class="card-title">Account Information</span></div>
    <div class="info-list">
      <div class="info-row"><span class="info-label">Full Name</span><span class="info-value"><?= e($account['full_name']) ?></span></div>
      <div class="info-row"><span class="info-label">NIC</span><span class="info-value"><?= e($account['nic'] ?? '-') ?></span></div>
      <div class="info-row"><span class="info-label">Email Address</span><span class="info-value"><?= e($account['email'] ?: 'Not provided') ?></span></div>
      <div class="info-row"><span class="info-label">Mobile Number</span><span class="info-value"><?= e($account['phone']) ?></span></div>
      <div class="info-row"><span class="info-label">Joined</span><span class="info-value"><?= e(dt($account['created_at'], 'd M Y')) ?></span></div>
    </div>
  </div>

  <div class="card info-card">
    <div class="card-header"><span class="card-title">Vehicle (set by the Admin)</span></div>
    <?php if ($vehicle === null): ?>
      <p class="muted">No vehicle details are recorded. Ask the Admin to add them.</p>
    <?php else: ?>
      <div class="info-list">
        <div class="info-row"><span class="info-label">Vehicle Type</span><span class="info-value"><?= e(str_replace('_', ' ', $vehicle['vehicle_type'])) ?></span></div>
        <div class="info-row"><span class="info-label">Vehicle Number</span><span class="info-value"><?= e($vehicle['vehicle_number']) ?></span></div>
        <div class="info-row"><span class="info-label">Availability</span><span class="info-value"><?= e(str_replace('_', ' ', $vehicle['availability_status'])) ?></span></div>
      </div>
    <?php endif; ?>
  </div>
</div>
