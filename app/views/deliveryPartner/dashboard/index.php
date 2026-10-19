<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>PharmaSync — Driver Command Center</title>
<link rel="stylesheet" href="<?= asset('assets/css/DeliveryPartner/tokens.css') ?>" />
<link rel="stylesheet" href="<?= asset('assets/css/DeliveryPartner/chrome.css') ?>" />
<link rel="stylesheet" href="<?= asset('assets/css/DeliveryPartner/pages.css') ?>" />
</head>
<body data-page="dashboard" data-page-title="Driver Command Center" data-user-name="<?= e($user['name'] ?? $user['full_name'] ?? 'Driver') ?>" data-user-role="On Shift" data-user-initials="AR">

<div class="app">
  <div id="sidebar-root"><?php require __DIR__ . '/../partials/sidebar.php'; ?></div>
  <div class="main">
    <div id="topbar-root"><?php require __DIR__ . '/../partials/topbar.php'; ?></div>

    <main class="content">

      <!-- Welcome header -->
      <div class="welcome">
        <div>
          <h2>Hello, Kasun Bandara <a href="<?= url('/deliveryPartner/profile') ?>">Profile</a></h2>
        </div>
        <div class="welcome-actions">
          <div class="status-pill">
            <span class="dot"></span>
            <span>DRIVING SYSTEM ACTIVE</span>
          </div>
          <a href="<?= url('/deliveryPartner/deliveries') ?>" class="btn-primary">My Deliveries</a>
        </div>
      </div>

      <!-- Delivery counts. Static for now: Step 6 fills them from the deliveries table. -->
      <div class="metric-grid">
        <div class="metric-card">
          <div class="metric-top">
            <span class="metric-label">ASSIGNED TO ME</span>
            <svg class="icon" viewBox="0 0 24 24"><path d="M3 12h18M3 6h18M3 18h18"/></svg>
          </div>
          <div class="metric-bottom">
            <span class="metric-value">—</span>
          </div>
        </div>

        <div class="metric-card">
          <div class="metric-top">
            <span class="metric-label">IN TRANSIT</span>
            <svg class="icon" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/></svg>
          </div>
          <div class="metric-bottom">
            <span class="metric-value">—</span>
          </div>
        </div>

        <div class="metric-card">
          <div class="metric-top">
            <span class="metric-label">DELIVERED TODAY</span>
            <svg class="icon" viewBox="0 0 24 24"><path d="M20 6L9 17l-5-5"/></svg>
          </div>
          <div class="metric-bottom">
            <span class="metric-value">—</span>
          </div>
        </div>
      </div>

      <!-- Recent deliveries table -->
      <div class="card table-card">
        <div class="table-header">
          <span class="card-title">Recent Deliveries</span>
          <a href="<?= url('/deliveryPartner/delivery-history') ?>" class="view-all">
            View History
            <svg class="icon" viewBox="0 0 24 24"><path d="M9 18l6-6-6-6"/></svg>
          </a>
        </div>

        <div class="table-scroll">
          <table>
            <thead>
              <tr>
                <th>Date</th>
                <th>Order ID</th>
                <th>Type</th>
                <th>Status</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <tr class="row-link" onclick="window.location='<?= url('/deliveryPartner/order-detail') ?>?id=PH-9021-A'">
                <td>2024-10-23 14:12</td>
                <td class="order-id"><a class="order-id-link" href="<?= url('/deliveryPartner/order-detail') ?>?id=PH-9021-A" onclick="event.stopPropagation()">#PH-9021-A</a></td>
                <td><span class="badge cold-chain">Cold Chain</span></td>
                <td>
                  <div class="status-cell">
                    <span class="dot"></span>
                    <span>In Transit</span>
                  </div>
                </td>
                <td onclick="event.stopPropagation()">
                  <div class="dropdown-wrap">
                    <button class="row-menu dropdown-toggle" aria-label="More options"><svg class="icon" viewBox="0 0 24 24"><circle cx="12" cy="5" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="12" cy="19" r="1"/></svg></button>
                    <div class="dropdown-menu">
                      <a class="dropdown-item" href="<?= url('/deliveryPartner/order-detail') ?>?id=PH-9021-A"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 8v4M12 16h.01"/></svg>View Details</a>
                    </div>
                  </div>
                </td>
              </tr>
              <tr class="row-link" onclick="window.location='<?= url('/deliveryPartner/order-detail') ?>?id=PH-8812-B'">
                <td>2024-10-23 13:45</td>
                <td class="order-id"><a class="order-id-link" href="<?= url('/deliveryPartner/order-detail') ?>?id=PH-8812-B" onclick="event.stopPropagation()">#PH-8812-B</a></td>
                <td><span class="badge standard">Standard</span></td>
                <td>
                  <div class="status-cell completed">
                    <svg class="icon" viewBox="0 0 24 24"><path d="M20 6L9 17l-5-5"/></svg>
                    <span>Completed</span>
                  </div>
                </td>
                <td onclick="event.stopPropagation()">
                  <div class="dropdown-wrap">
                    <button class="row-menu dropdown-toggle" aria-label="More options"><svg class="icon" viewBox="0 0 24 24"><circle cx="12" cy="5" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="12" cy="19" r="1"/></svg></button>
                    <div class="dropdown-menu">
                      <a class="dropdown-item" href="<?= url('/deliveryPartner/order-detail') ?>?id=PH-8812-B"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 8v4M12 16h.01"/></svg>View Details</a>
                    </div>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- mobile stacked view -->
        <div class="delivery-cards">
          <a class="delivery-card" href="<?= url('/deliveryPartner/order-detail') ?>?id=PH-9021-A">
            <div class="delivery-card-top">
              <span class="delivery-card-id">#PH-9021-A</span>
              <span class="badge cold-chain">Cold Chain</span>
            </div>
            <div class="delivery-card-row"><span>Date</span><span>2024-10-23 14:12</span></div>
            <div class="delivery-card-row">
              <span>Status</span>
              <span class="status-cell"><span class="dot"></span>In Transit</span>
            </div>
          </a>
          <a class="delivery-card" href="<?= url('/deliveryPartner/order-detail') ?>?id=PH-8812-B">
            <div class="delivery-card-top">
              <span class="delivery-card-id">#PH-8812-B</span>
              <span class="badge standard">Standard</span>
            </div>
            <div class="delivery-card-row"><span>Date</span><span>2024-10-23 13:45</span></div>
            <div class="delivery-card-row">
              <span>Status</span>
              <span class="status-cell completed"><svg class="icon" viewBox="0 0 24 24"><path d="M20 6L9 17l-5-5"/></svg>Completed</span>
            </div>
          </a>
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
