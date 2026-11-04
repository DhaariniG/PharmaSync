<?php
// The header is shared by every customer page, so it asks the models for
// its own small numbers instead of every controller passing them in.
$__user = $_SESSION['user'] ?? null;

// Cart count from the database. Guests have no cart.
$__cartCount = $__user ? (new CustomerCart())->count((int) Session::id()) : 0;

// Active medicine names for the search suggestions (search-suggest.js).
$__suggestions = (new CustomerMedicine())->suggestionList();
$__unreadCount = 0;
if ($__user) {   // guests have no inbox
    $__unreadCount = (new CustomerNotification())->unreadCount((int) Session::id());
}
// Current path, with the install folder AND the /customer segment removed,
// so the nav rules in sidebar.php stay written as '/orders', '/profile' etc.
$__currentPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$base = rtrim(parse_url(BASE_URL, PHP_URL_PATH) ?? '', '/');
if ($base !== '' && strpos($__currentPath, $base) === 0) {
    $__currentPath = substr($__currentPath, strlen($base));
}
$__rolePrefix = '/' . ROLE_SLUGS[Status::ROLE_CUSTOMER];
if (strpos($__currentPath, $__rolePrefix) === 0) {
    $__currentPath = substr($__currentPath, strlen($__rolePrefix));
}
if ($__currentPath === '' || $__currentPath === false) {
    $__currentPath = '/';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PharmaSync — Customer</title>

    <?php require APP_PATH . '/views/partials/shared_head.php'; ?>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/Customer/style.css">
</head>
<body>

<div class="ps-shell">
  <?php require __DIR__ . '/sidebar.php'; ?>

  <div class="ps-main">
    <header class="ps-topbar">
      <button class="btn btn-sm lg-hidden" type="button" id="psSidebarToggle"><?= icon('menu') ?></button>

      <form action="<?= e(url('/customer/search')) ?>" method="GET" class="ps-search-wrap relative">
        <?= icon('search', 'small') ?>
        <input type="text" name="q" class="ps-search w-100" placeholder="Search medicines..." data-suggest data-product-url="<?= e(url('/customer/product/')) ?>">
        <ul class="ps-suggest" hidden></ul>
      </form>

      <div class="ms-auto flex middle gap-3">
        <a href="<?= BASE_URL ?>/customer/cart" class="relative text-dark" title="Cart">
          <?= icon('shopping-cart', 'size-5') ?>
          <?php if ($__cartCount > 0): ?>
            <span class="ps-cart-badge absolute"><?= (int) $__cartCount ?></span>
          <?php endif; ?>
        </a>
        <?php if ($__user): ?>
        <a href="<?= BASE_URL ?>/customer/notifications" class="ps-bell nounderline" title="Notifications">
          <?= icon('bell') ?>
          <?php if ($__unreadCount > 0): ?><span class="dot"></span><?php endif; ?>
        </a>
        <?php endif; ?>
        <?php if ($__user): ?>
          <div class="ps-menu">
            <a class="flex middle gap-2 text-dark nounderline" href="#" role="button" data-menu-toggle>
              <span class="hidden md-inline semibold small"><?= e($__user['name']) ?></span>
              <div class="ps-avatar sm"><?= e(initials($__user['name'])) ?></div>
            </a>
            <div class="ps-menu-list">
              <a href="<?= BASE_URL ?>/customer/profile"><?= icon('user', 'me-2') ?>Profile</a>
              <a href="<?= BASE_URL ?>/customer/orders"><?= icon('package', 'me-2') ?>My Orders</a>
              <a href="<?= BASE_URL ?>/customer/settings"><?= icon('settings', 'me-2') ?>Settings</a>
              <div class="divider"></div>
              <form method="post" action="<?= url('/' . AUTH_SLUG . '/logout') ?>">
                <?= csrf_field() ?>
                <button type="submit" class="ps-menu-item text-danger"><?= icon('log-out', 'me-2') ?>Sign out</button>
              </form>
            </div>
          </div>
        <?php else: ?>
          <a href="<?= url('/' . AUTH_SLUG . '/login') ?>" class="btn btn-ps-outline btn-sm">Log in</a>
          <a href="<?= url('/' . AUTH_SLUG . '/register') ?>" class="btn btn-ps-primary btn-sm lg-only">Create account</a>
        <?php endif; ?>
      </div>
    </header>

    <?php if ($__flash = $_SESSION['flash'] ?? null): ?>
      <?php foreach ($__flash as $__type => $__msg): ?>
        <div class="note note-<?= e($__type) ?> show rounded-0 mb-0 text-center" data-autohide role="alert">
          <?= e($__msg) ?>
          <button type="button" class="close-x" data-dismiss-alert aria-label="Close"></button>
        </div>
      <?php endforeach; unset($_SESSION['flash']); endif; ?>

    <main class="ps-content">
