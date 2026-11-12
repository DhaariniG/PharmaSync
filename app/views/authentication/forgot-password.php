<?php
/**
 * Forgot password - STEP 1: NIC + mobile number (NIC change, D9).
 * The answer is always the same, whether or not the details match, and
 * always goes on to step 2 (reset-password.php). The code is "sent" by
 * SMS only when they match (demo: Admin > SMS inbox).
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
    <title>Forgot Password - PharmaSync</title>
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

        <form class="auth-form" method="post" action="<?= url('/' . AUTH_SLUG . '/forgot-password') ?>">
            <?= csrf_field() ?>
            <div class="form-header">
                <h2>Reset your password</h2>
                <p>Enter your NIC and the mobile number on your account. We will send a one-time code to that mobile.</p>
            </div>

            <div class="form-group">
                <label for="forgot-nic">NIC</label>
                <div class="input-icon-wrapper">
                    <?= icon('id-card', 'input-icon') ?>
                    <input type="text" id="forgot-nic" name="nic" placeholder="e.g. 199123405678 or 912345678V" class="form-control padded-input" autocomplete="username" maxlength="20" required>
                </div>
            </div>

            <div class="form-group">
                <label for="forgot-phone">Mobile Number</label>
                <div class="input-icon-wrapper">
                    <?= icon('phone', 'input-icon') ?>
                    <input type="tel" id="forgot-phone" name="phone" placeholder="e.g. 077 123 4567" class="form-control padded-input" autocomplete="tel" maxlength="20" required>
                </div>
            </div>

            <button type="submit" class="btn btn-primary">
                <span>Send Code</span><?= icon('send') ?>
            </button>

            <a href="<?= url('/' . AUTH_SLUG . '/login') ?>" class="back-link"><?= icon('arrow-left') ?>Back to log in</a>
        </form>

    </div>
</main>
</body>
</html>
