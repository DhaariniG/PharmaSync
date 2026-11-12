<?php
// Left navigation, shared by every Pharmacist page.
// $active_page is set by the controller and decides which link is highlighted.
$active_page = $active_page ?? '';
?>
<div class="ui-scrim" data-ui-scrim></div>
<aside class="sidebar" data-ui-sidebar>
    <div class="logo-area">
        <?php $brand_sub = 'Pharmacist Portal'; require APP_PATH . '/views/partials/brand.php'; ?>
    </div>

    <nav class="nav-links">
        <a href="<?= url('/pharmacist/dashboard') ?>" class="nav-item <?= $active_page === 'dashboard' ? 'active' : '' ?>">
            <i data-lucide="layout-dashboard"></i> Dashboard
        </a>
        <a href="<?= url('/pharmacist/prescriptions') ?>" class="nav-item <?= $active_page === 'prescriptions' ? 'active' : '' ?>">
            <i data-lucide="clipboard-list"></i> Prescription Queue
        </a>
        <a href="<?= url('/pharmacist/orders') ?>" class="nav-item <?= $active_page === 'orders' ? 'active' : '' ?>">
            <i data-lucide="package-check"></i> Online Orders
        </a>
        <a href="<?= url('/pharmacist/pickup') ?>" class="nav-item <?= $active_page === 'pickup' ? 'active' : '' ?>">
            <i data-lucide="hand-coins"></i> Pickup Handover
        </a>
        <a href="<?= url('/pharmacist/delivery-issues') ?>" class="nav-item <?= $active_page === 'delivery-issues' ? 'active' : '' ?>">
            <i data-lucide="triangle-alert"></i> Delivery Issues
        </a>
        <a href="<?= url('/pharmacist/medicines') ?>" class="nav-item <?= $active_page === 'medicines' ? 'active' : '' ?>">
            <i data-lucide="package"></i> Medicine Availability
        </a>
        <a href="<?= url('/pharmacist/sales') ?>" class="nav-item <?= $active_page === 'sales' ? 'active' : '' ?>">
            <i data-lucide="shopping-cart"></i> Physical Sale
        </a>
        <a href="<?= url('/pharmacist/customers') ?>" class="nav-item <?= $active_page === 'customers' ? 'active' : '' ?>">
            <i data-lucide="users"></i> Customers
        </a>
        <a href="<?= url('/pharmacist/history') ?>" class="nav-item <?= $active_page === 'history' ? 'active' : '' ?>">
            <i data-lucide="history"></i> Order History
        </a>
        <a href="<?= url('/pharmacist/reports/sales') ?>" class="nav-item <?= $active_page === 'reports' ? 'active' : '' ?>">
            <i data-lucide="bar-chart-2"></i> Sales Report
        </a>
    </nav>

    <div class="sidebar-footer">
        <a href="<?= url('/pharmacist/notifications') ?>" class="nav-item <?= $active_page === 'notifications' ? 'active' : '' ?>">
            <i data-lucide="bell"></i> Notifications
        </a>
        <a href="<?= url('/pharmacist/settings') ?>" class="nav-item <?= $active_page === 'settings' ? 'active' : '' ?>">
            <i data-lucide="settings"></i> Profile &amp; Settings
        </a>
        <?php /* Logout is POST-only + CSRF (a GET link could be triggered by another site). */ ?>
        <form method="post" action="<?= url('/' . AUTH_SLUG . '/logout') ?>" class="sidebar-logout-form">
            <?= csrf_field() ?>
            <button type="submit" class="nav-item logout">
                <i data-lucide="log-out"></i> Logout
            </button>
        </form>
    </div>
</aside>
