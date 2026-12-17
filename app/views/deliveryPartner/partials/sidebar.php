<?php
// The signed-in partner's name for the card at the bottom (from the session).
$sidebarName = (string) Session::name();
?>
<div class="sidebar-scrim" id="sidebarScrim" data-ui-own-scrim></div>

<aside class="sidebar" id="sidebar" data-ui-own-drawer>
  <div class="sidebar-top">
    <div class="brand">
      <?php $brand_sub = 'Delivery Partner'; require APP_PATH . '/views/partials/brand.php'; ?>
    </div>

    <nav class="nav-group sidebar-nav">
      <a href="<?= e(url('/deliveryPartner/dashboard')) ?>" class="nav-link<?= $active_page === 'dashboard' ? ' active' : '' ?>">
        <?= icon('layout-grid') ?>
        Dashboard
      </a>
      <a href="<?= e(url('/deliveryPartner/deliveries')) ?>" class="nav-link<?= $active_page === 'deliveries' ? ' active' : '' ?>">
        <?= icon('truck') ?>
        Deliveries
      </a>
      <a href="<?= e(url('/deliveryPartner/history')) ?>" class="nav-link<?= $active_page === 'history' ? ' active' : '' ?>">
        <?= icon('clock') ?>
        History
      </a>
      <a href="<?= e(url('/deliveryPartner/notifications')) ?>" class="nav-link<?= $active_page === 'notifications' ? ' active' : '' ?>">
        <?= icon('bell') ?>
        Notifications
      </a>
      <a href="<?= e(url('/deliveryPartner/profile')) ?>" class="nav-link<?= $active_page === 'profile' ? ' active' : '' ?>">
        <?= icon('user') ?>
        Profile
      </a>
    </nav>

    <nav class="nav-group with-border sidebar-nav">
      <?php /* Logout is POST-only + CSRF (a GET link could be triggered by another site). */ ?>
      <form method="post" action="<?= e(url('/' . AUTH_SLUG . '/logout')) ?>" class="sidebar-logout-form">
        <?= csrf_field() ?>
        <button type="submit" class="nav-link">
          <?= icon('log-out') ?>
          Logout
        </button>
      </form>
    </nav>
  </div>

  <div class="profile-card">
    <div class="profile-avatar"><?= e(mb_strtoupper(mb_substr($sidebarName, 0, 1))) ?></div>
    <div class="profile-meta">
      <p><?= e($sidebarName) ?></p>
      <p>Delivery Partner</p>
    </div>
  </div>
</aside>
