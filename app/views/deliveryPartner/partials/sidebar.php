<?php
// The signed-in partner's name for the card at the bottom (from the session).
$sidebarName = (string) Session::name();
?>
<div class="sidebar-scrim" id="sidebarScrim"></div>

<aside class="sidebar" id="sidebar">
  <div class="sidebar-top">
    <div class="brand">
      <h1>PharmaSync</h1>
      <p>Delivery Partner</p>
    </div>

    <nav class="nav-group sidebar-nav">
      <a href="<?= e(url('/deliveryPartner/dashboard')) ?>" class="nav-link<?= $active_page === 'dashboard' ? ' active' : '' ?>">
        <svg class="icon" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2"/></svg>
        Dashboard
      </a>
      <a href="<?= e(url('/deliveryPartner/deliveries')) ?>" class="nav-link<?= $active_page === 'deliveries' ? ' active' : '' ?>">
        <svg class="icon" viewBox="0 0 24 24"><path d="M3 12h18M3 6h18M3 18h18"/></svg>
        Deliveries
      </a>
      <a href="<?= e(url('/deliveryPartner/history')) ?>" class="nav-link<?= $active_page === 'history' ? ' active' : '' ?>">
        <svg class="icon" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/></svg>
        History
      </a>
      <a href="<?= e(url('/deliveryPartner/notifications')) ?>" class="nav-link<?= $active_page === 'notifications' ? ' active' : '' ?>">
        <svg class="icon" viewBox="0 0 24 24"><path d="M12 2a5 5 0 00-5 5v4l-2 4h14l-2-4V7a5 5 0 00-5-5z"/></svg>
        Notifications
      </a>
      <a href="<?= e(url('/deliveryPartner/profile')) ?>" class="nav-link<?= $active_page === 'profile' ? ' active' : '' ?>">
        <svg class="icon" viewBox="0 0 24 24"><path d="M4 4h16v16H4z"/></svg>
        Profile
      </a>
    </nav>

    <nav class="nav-group with-border sidebar-nav">
      <?php /* Logout is POST-only + CSRF (a GET link could be triggered by another site). */ ?>
      <form method="post" action="<?= e(url('/' . AUTH_SLUG . '/logout')) ?>" class="sidebar-logout-form">
        <?= csrf_field() ?>
        <button type="submit" class="nav-link">
          <svg class="icon" viewBox="0 0 24 24"><path d="M17 7l-1.41 1.41L18.17 11H8v2h10.17l-2.58 2.58L17 17l5-5zM4 5h8V3H4v18h8v-2H4V5z"/></svg>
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
