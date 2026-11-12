<?php
/**
 * Register, case c: claim a counter record (NIC change, D6b).
 * The pharmacy already has a record for this NIC (made at the counter) but
 * no password. A one-time code was sent to the mobile ON FILE; only the
 * person holding that phone can finish. Same layout and classes as
 * reset-password.php. The code itself is never shown on this page.
 *
 * Variables: $masked_mobile (e.g. 077****567), $flash (type => message).
 */
$flash         = $flash ?? [];
$masked_mobile = $masked_mobile ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Verify Your Mobile - PharmaSync</title>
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

        <form class="auth-form" method="post" action="<?= url('/' . AUTH_SLUG . '/register/verify') ?>">
            <?= csrf_field() ?>

            <div class="form-header">
                <h2>Verify your mobile</h2>
                <p>We sent a code to the mobile number on file (<?= e($masked_mobile) ?>). Enter it and choose a password. The code expires in 10 minutes.</p>
            </div>

            <div class="form-group">
                <label for="code">Code</label>
                <div class="input-icon-wrapper">
                    <?= icon('shield-check', 'input-icon') ?>
                    <input type="text" id="code" name="code" class="form-control padded-input" placeholder="6 digits" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required>
                </div>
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
                <span>Set Up Online Access</span><?= icon('check') ?>
            </button>

            <a href="<?= url('/' . AUTH_SLUG . '/register') ?>" class="back-link"><?= icon('arrow-left') ?>Back to register</a>
        </form>

    </div>
</main>
</body>
</html>
