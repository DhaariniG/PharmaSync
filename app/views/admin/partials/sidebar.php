<?php
// Admin sidebar. The signed-in user's name comes from the session.
// $po_pending_count and $unread_notifications are added to every page by
// AdminBaseController; pages not built on it yet simply show no badge.
$adminName     = Session::name() ?? 'Admin';
$adminWords    = preg_split('/\s+/', trim($adminName));
$adminInitials = strtoupper(substr($adminWords[0], 0, 1) . (count($adminWords) > 1 ? substr(end($adminWords), 0, 1) : ''));
$poPending     = (int) ($po_pending_count ?? 0);
$unreadCount   = (int) ($unread_notifications ?? 0);
?>
<div class="ui-scrim" data-ui-scrim></div>
<aside class="sidebar" data-ui-sidebar>
  <div class="sidebar-brand">
    <?php $brand_sub = 'Admin Terminal'; require APP_PATH . '/views/partials/brand.php'; ?>
  </div>

  <nav class="sidebar-nav">
    <a href="<?= BASE_URL ?>/admin/dashboard" data-nav="dashboard">
      <i data-lucide="layout-grid"></i> Dashboard
    </a>
    <a href="<?= BASE_URL ?>/admin/notifications" data-nav="notifications">
      <i data-lucide="bell"></i> Notifications
      <?php if ($unreadCount > 0): ?>
      <span class="nav-badge" title="Unread notifications"><?= $unreadCount ?></span>
      <?php endif; ?>
    </a>
    <a href="<?= BASE_URL ?>/admin/accounts" data-nav="accounts">
      <i data-lucide="users"></i> Accounts
    </a>
    <a href="<?= BASE_URL ?>/admin/orders" data-nav="orders">
      <i data-lucide="shopping-cart"></i> Orders
    </a>
    <a href="<?= BASE_URL ?>/admin/promo-codes" data-nav="promo-codes">
      <i data-lucide="tag"></i> Promo Codes
    </a>
    <a href="<?= BASE_URL ?>/admin/prescriptions" data-nav="prescriptions">
      <i data-lucide="file-text"></i> Prescriptions
    </a>
    <a href="<?= BASE_URL ?>/admin/deliveries" data-nav="deliveries">
      <i data-lucide="truck"></i> Deliveries
    </a>
    <a href="<?= BASE_URL ?>/admin/inventory" data-nav="inventory">
      <i data-lucide="clipboard-list"></i> Inventory
    </a>
    <a href="<?= BASE_URL ?>/admin/suppliers" data-nav="suppliers">
      <i data-lucide="warehouse"></i> Suppliers
    </a>
    <a href="<?= BASE_URL ?>/admin/purchase-orders" data-nav="purchase-orders">
      <i data-lucide="clipboard-check"></i> PO Approvals
      <?php if ($poPending > 0): ?>
      <span class="nav-badge" title="Purchase orders waiting for approval"><?= $poPending ?></span>
      <?php endif; ?>
    </a>
    <a href="<?= BASE_URL ?>/admin/payment-issues" data-nav="payment-issues">
      <i data-lucide="receipt"></i> Payment Issues
    </a>
    <a href="<?= BASE_URL ?>/admin/feedback" data-nav="feedback">
      <i data-lucide="message-square-warning"></i> Feedback
    </a>
    <a href="<?= BASE_URL ?>/admin/audit-logs" data-nav="audit-logs">
      <i data-lucide="scroll-text"></i> Audit Logs
    </a>
    <a href="<?= BASE_URL ?>/admin/sms-inbox" data-nav="sms-inbox">
      <i data-lucide="messages-square"></i> SMS Inbox (demo)
    </a>
    <a href="<?= BASE_URL ?>/admin/reports" data-nav="reports">
      <i data-lucide="bar-chart-2"></i> Reports
    </a>
    <a href="<?= BASE_URL ?>/admin/settings" data-nav="settings">
      <i data-lucide="settings"></i> Settings
    </a>
    <?php /* Logout is POST-only + CSRF (a GET link could be triggered by another site). */ ?>
    <form method="post" action="<?= url('/' . AUTH_SLUG . '/logout') ?>" class="sidebar-logout-form" id="logoutForm">
      <?= csrf_field() ?>
      <button type="submit" data-nav="logout" data-logout-open>
        <i data-lucide="log-out"></i> Logout
      </button>
    </form>
  </nav>

  <a class="sidebar-footer" href="<?= BASE_URL ?>/admin/profile" title="My Profile">
    <div class="avatar sidebar-avatar"><?= e($adminInitials) ?></div>
    <div>
      <div class="sidebar-user-name"><?= e($adminName) ?></div>
      <div class="sidebar-user-role">Administrator &middot; My Profile</div>
    </div>
  </a>
</aside>


<div class="logout-modal" id="logoutModal" aria-hidden="true">
  <div class="logout-modal-card" role="dialog" aria-modal="true" aria-labelledby="logoutModalTitle">
    <div class="logout-modal-icon"><i data-lucide="log-out"></i></div>
    <h2 id="logoutModalTitle">Logout</h2>
    <p>Are you sure you want to logout from PharmaSync?</p>
    <div class="logout-modal-actions">
      <button type="button" class="btn btn-outline" data-logout-cancel>Cancel</button>
      <?php /* form="logoutForm" submits the sidebar's logout form above. */ ?>
      <button type="submit" form="logoutForm" class="btn btn-danger logout-confirm-btn">
        <i data-lucide="log-out"></i> Logout
      </button>
    </div>
  </div>
</div>
