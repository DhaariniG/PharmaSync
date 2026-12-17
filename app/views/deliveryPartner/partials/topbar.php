<header class="topbar">
  <div class="topbar-left">
    <button class="menu-toggle" id="menuToggle" aria-label="Open menu">
      <svg class="icon" viewBox="0 0 24 24"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
    </button>
    <span class="page-title"><?= e($page_title) ?></span>
    <?php /* Searches my active deliveries (same as the search on the Deliveries page). */ ?>
    <form class="search-box" method="get" action="<?= e(url('/deliveryPartner/deliveries')) ?>">
      <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
      <input type="text" name="q" placeholder="Search order reference or customer" aria-label="Search deliveries">
    </form>
  </div>
  <div class="topbar-right">
    <a href="<?= e(url('/deliveryPartner/notifications')) ?>" class="icon-btn" title="Notifications" aria-label="<?= (int) $unread_notifications ?> unread notifications">
      <svg class="icon" viewBox="0 0 24 24"><path d="M12 2a5 5 0 00-5 5v4l-2 4h14l-2-4V7a5 5 0 00-5-5z"/></svg>
      <?php if ($unread_notifications > 0): ?>
        <span class="count-badge"><?= (int) $unread_notifications ?></span>
      <?php endif; ?>
    </a>
    <div class="divider-v"></div>
    <div class="user-chip">
      <div class="avatar"><?= e(mb_strtoupper(mb_substr((string) Session::name(), 0, 1))) ?></div>
      <div class="meta">
        <p><?= e(Session::name()) ?></p>
        <p>DELIVERY PARTNER</p>
      </div>
    </div>
  </div>
</header>
