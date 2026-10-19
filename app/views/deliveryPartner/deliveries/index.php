<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>PharmaSync — Deliveries</title>
<link rel="stylesheet" href="<?= asset('assets/css/DeliveryPartner/tokens.css') ?>" />
<link rel="stylesheet" href="<?= asset('assets/css/DeliveryPartner/chrome.css') ?>" />
<link rel="stylesheet" href="<?= asset('assets/css/DeliveryPartner/pages.css') ?>" />
</head>
<body data-page="deliveries" data-page-title="Deliveries" data-user-name="<?= e($user['name'] ?? $user['full_name'] ?? 'Driver') ?>" data-user-role="On Shift" data-user-initials="AR">

<div class="app">
  <div id="sidebar-root"><?php require __DIR__ . '/../partials/sidebar.php'; ?></div>
  <div class="main">
    <div id="topbar-root"><?php require __DIR__ . '/../partials/topbar.php'; ?></div>

    <main class="content">

      <!-- Page header -->
      <div class="page-header-row">
        <div>
          <h2 class="page-heading">My Deliveries</h2>
          <p class="page-subheading">Deliveries the Admin has assigned to you.</p>
        </div>
      </div>

      <!-- Deliveries table. Static for now: Step 6 lists the partner's own rows from the database. -->
      <div class="card table-card">
        <div class="table-header deliveries-table-header">
          <div class="delivery-tabs" id="deliveryTabs">
            <button class="tab-btn active" data-filter="all">All Deliveries</button>
            <button class="tab-btn" data-filter="pending">Pending</button>
            <button class="tab-btn" data-filter="transit">In Transit</button>
          </div>
          <div class="form-group">
            <input type="text" id="filterSearch" placeholder="Search by order or address" />
          </div>
        </div>

        <div class="table-scroll">
          <table>
            <thead>
              <tr>
                <th>Delivery ID</th>
                <th>Destination</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              <tr data-status="issue" class="row-link" onclick="window.location='<?= url('/deliveryPartner/order-detail') ?>?id=PH-2024-8841'">
                <td class="order-id"><a class="order-id-link" href="<?= url('/deliveryPartner/order-detail') ?>?id=PH-2024-8841" onclick="event.stopPropagation()">#PH-2024-8841</a></td>
                <td>
                  <div class="dest-cell">
                    <span class="dest-name">12,deans road</span>
                  </div>
                </td>
                <td><span class="status-badge issue">Issue</span></td>
              </tr>

              <tr data-status="transit" class="row-link" onclick="window.location='<?= url('/deliveryPartner/order-detail') ?>?id=PH-2024-8842'">
                <td class="order-id"><a class="order-id-link" href="<?= url('/deliveryPartner/order-detail') ?>?id=PH-2024-8842" onclick="event.stopPropagation()">#PH-2024-8842</a></td>
                <td>
                  <div class="dest-cell">
                    <span class="dest-name">901, Shanthi road</span>
                  </div>
                </td>
                <td><span class="status-badge transit">In Transit</span></td>
              </tr>

              <tr data-status="pending" class="row-link" onclick="window.location='<?= url('/deliveryPartner/order-detail') ?>?id=PH-2024-8843'">
                <td class="order-id"><a class="order-id-link" href="<?= url('/deliveryPartner/order-detail') ?>?id=PH-2024-8843" onclick="event.stopPropagation()">#PH-2024-8843</a></td>
                <td>
                  <div class="dest-cell">
                    <span class="dest-name">33, Nihal lane, Kotte</span>
                  </div>
                </td>
                <td><span class="status-badge pending">Pending</span></td>
              </tr>

              <tr data-status="delivered" class="row-link" onclick="window.location='<?= url('/deliveryPartner/order-detail') ?>?id=PH-2024-8839'">
                <td class="order-id"><a class="order-id-link" href="<?= url('/deliveryPartner/order-detail') ?>?id=PH-2024-8839" onclick="event.stopPropagation()">#PH-2024-8839</a></td>
                <td>
                  <div class="dest-cell">
                    <span class="dest-name">Royak Lane, Colpetty</span>
                  </div>
                </td>
                <td><span class="status-badge delivered">Delivered</span></td>
              </tr>
            </tbody>
          </table>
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
