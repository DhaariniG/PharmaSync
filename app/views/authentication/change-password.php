<?php
/**
 * Change a TEMPORARY password (NIC login change, D7).
 *
 * Every page sends a user with must_change_password = 1 here
 * (Controller::__construct), until they choose a new password.
 * Same layout and classes as reset-password.php (login.css); the
 * "Log out" button reuses the shared ui-btn classes.
 *
 * Variables: $flash (type => message).
 */
$flash = $flash ?? [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Change Password - PharmaSync</title>
    <?php require APP_PATH . '/views/partials/shared_head.php'; ?>
    <link rel="stylesheet" href="<?= asset('assets/css/Authentication/login.css') ?>">
</head>
<body>
<main class="auth-workspace auth-single">
    <div class="auth-container">

        <div class="mobile-logo show"><?php require APP_PATH . '/views/partials/brand.php'; ?></div>

        <?php foreach ($flash as $type => $message): ?>
            <div class="alert alert-<?= $type === 'success' ? 'success' : 'danger' ?>" role="alert"><?= e($message) ?></div>
        <?php endforeach; ?>

        <form class="auth-form" method="post" action="<?= url('/' . AUTH_SLUG . '/change-password') ?>">
            <?= csrf_field() ?>

            <div class="form-header">
                <h2>Choose a new password</h2>
                <p>Hello <?= e(Session::name()) ?>, you are using a temporary password. Choose your own password to continue.</p>
            </div>

            <div class="form-group">
                <label for="password">New Password</label>
                <div class="input-icon-wrapper">
                    <?= icon('lock', 'input-icon') ?>
                    <input type="password" id="password" name="password" class="form-control padded-input" placeholder="At least 8 characters" autocomplete="new-password" minlength="8" required>
                </div>
            </div>

            <div class="form-group">
                <label for="password_confirm">Confirm New Password</label>
                <div class="input-icon-wrapper">
                    <?= icon('lock', 'input-icon') ?>
                    <input type="password" id="password_confirm" name="password_confirm" class="form-control padded-input" placeholder="Repeat new password" autocomplete="new-password" minlength="8" required>
                </div>
            </div>

            <button type="submit" class="btn btn-primary">
                <span>Save New Password</span><?= icon('check') ?>
            </button>

            <?php // form="logoutForm" makes this button submit the logout form below, not this one.
                  // It sits here only so it gets the same spacing as the other buttons. ?>
            <button type="submit" form="logoutForm" class="ui-btn ui-btn-secondary"><?= icon('log-out') ?>Log out</button>
        </form>

        <?php // Logout is POST only (with CSRF), like everywhere else. Forms cannot be nested, so it is its own form. ?>
        <form id="logoutForm" method="post" action="<?= url('/' . AUTH_SLUG . '/logout') ?>">
            <?= csrf_field() ?>
        </form>

    </div>
</main>
</body>
</html>
