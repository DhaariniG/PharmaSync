<header class="topbar">
  <div class="topbar-left">
    <button class="menu-toggle" id="menuToggle" aria-label="Open menu">
      <svg class="icon" viewBox="0 0 24 24"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
    </button>
    <span class="page-title" id="topbarPageTitle">Driver Command Center</span>
    <div class="search-box">
      <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
      <input type="text" placeholder="Search deliveries...">
    </div>
  </div>
  <div class="topbar-right">
    <?php /* The Notifications screen is built in Step 6; this bell becomes a link to it then. */ ?>
    <button class="icon-btn" aria-label="Notifications">
      <svg class="icon" viewBox="0 0 24 24"><path d="M12 2a5 5 0 00-5 5v4l-2 4h14l-2-4V7a5 5 0 00-5-5z"/></svg>
      <span class="dot"></span>
    </button>
    <div class="divider-v"></div>
    <div class="user-chip">
      <div class="avatar" id="topbarAvatarInitials">AR</div>
      <div class="meta">
        <p id="topbarUserName">Alex Rivero</p>
        <p id="topbarUserRole">ONLINE</p>
      </div>
    </div>
  </div>
</header>
