<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>PharmaSync — Profile</title>
<link rel="stylesheet" href="<?= asset('assets/css/DeliveryPartner/tokens.css') ?>" />
<link rel="stylesheet" href="<?= asset('assets/css/DeliveryPartner/chrome.css') ?>" />
<link rel="stylesheet" href="<?= asset('assets/css/DeliveryPartner/pages.css') ?>" />
</head>
<body data-page="profile" data-page-title="Profile" data-user-name="<?= e($user['name'] ?? $user['full_name'] ?? 'Driver') ?>" data-user-role="Senior Delivery Partner" data-user-initials="SJ">

<div class="app">
  <div id="sidebar-root"><?php require __DIR__ . '/../partials/sidebar.php'; ?></div>
  <div class="main">
    <div id="topbar-root"><?php require __DIR__ . '/../partials/topbar.php'; ?></div>

    <main class="content">

      <!-- Profile header -->
      <div class="page-header-row">
        <div class="profile-identity">
          <div class="profile-avatar-lg">SJ</div>
          <div>
            <h2 class="page-heading">Kasun Bandara</h2>
            <p class="page-subheading"> &bull; Driver ID: #4829</p>
          </div>
        </div>
        <div class="welcome-actions">
          <a href="<?= url('/deliveryPartner/delivery-history') ?>" class="btn-outline">View History</a>
          <a href="<?= url('/deliveryPartner/edit-profile') ?>" class="btn-primary">Edit Profile</a>
        </div>
      </div>

      <!-- Account + Vehicle info -->
      <div class="lower-grid profile-grid">
        <div class="card info-card">
          <div class="card-header">
            <span class="card-title">Account Information</span>
          </div>
          <div class="info-list">
            <div class="info-row">
              <span class="info-label">Full Name</span>
              <span class="info-value">Kasun Bandara</span>
            </div>
            <div class="info-row">
              <span class="info-label">Email Address</span>
              <span class="info-value">jbandara@gmail.com</span>
            </div>
            <div class="info-row">
              <span class="info-label">Phone Number</span>
              <span class="info-value">0779239600</span>
            </div>
            <div class="info-row">
              <span class="info-label">Joined Date</span>
              <span class="info-value">March 14, 2022</span>
            </div>
          </div>
        </div>

        <div class="card info-card">
          <div class="card-header">
            <span class="card-title">Vehicle Specifications</span>
          </div>
          <div class="info-list">
            <div class="info-row">
              <span class="info-label">Vehicle Type</span>
              <span class="info-value">Climate Controlled Van</span>
            </div>
            <div class="info-row">
              <span class="info-label">License Plate</span>
              <span class="info-value">CBK 6766<span class="info-sub">Registered: 2023</span></span>
            </div>
            <div class="info-row">
              <span class="info-label">Operating Region</span>
              <span class="info-value">Western Province</span>
            </div>
            <div class="info-row">
              <span class="info-label">Cargo Capacity</span>
              <span class="info-value">450 Units<span class="info-sub">Cold-chain Optimized</span></span>
            </div>
          </div>
        </div>
      </div>

    </main>

    <footer class="app-footer">
      <div class="footer-left">
        <span class="footer-dot"></span>
        <span>PharmaSync Driver Logistics &bull; System status: All services operational</span>
      </div>
    </footer>
  </div>
</div>

<script src="<?= asset('assets/js/delivery-partner.js') ?>"></script>
</body>
</html>
