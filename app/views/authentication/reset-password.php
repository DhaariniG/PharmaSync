<?php
/**
 * Forgot password - STEP 2: the one-time code + a new password (NIC change, D9).
 * The NIC comes from the session (step 1) and is shown masked. Any wrong,
 * expired, used or locked code shows one message: "Invalid or expired code."
 *
 * Variables: $masked_nic (e.g. ********5678), $flash (type => message).
 */
$flash      = $flash ?? [];
$masked_nic = $masked_nic ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Set New Password - PharmaSync</title>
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

        <form class="auth-form" method="post" action="<?= url('/' . AUTH_SLUG . '/forgot-password/verify') ?>">
            <?= csrf_field() ?>

            <div class="form-header">
                <h2>Set new password</h2>
                <p>NIC <?= e($masked_nic) ?>. Enter the 6-digit code from the SMS and choose a new password. The code expires in 10 minutes.</p>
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
                <span>Update Password</span><?= icon('check') ?>
            </button>

            <a href="<?= url('/' . AUTH_SLUG . '/forgot-password') ?>" class="back-link"><?= icon('arrow-left') ?>Start again</a>
        </form>

    </div>
</main>
</body>
</html>
