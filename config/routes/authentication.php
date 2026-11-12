<?php
/**
 * Authentication routes.
 *
 * Paths are written WITHOUT the /authentication segment, so 'GET /login'
 * below is reachable at /authentication/login.
 *
 * Logout is POST only (with CSRF), so another site cannot sign people out
 * with a hidden link. To add a sign-out button to your own module:
 *
 *   <form method="post" action="<?= url('/' . AUTH_SLUG . '/logout') ?>">
 *       <?= csrf_field() ?>
 *       <button type="submit">Sign out</button>
 *   </form>
 */
return [

    'GET  /login'           => ['AuthenticationController', 'loginForm'],
    'POST /login'           => ['AuthenticationController', 'login'],
    // Register with NIC + mobile; /register/verify = claim a counter record
    // with the one-time code sent to the mobile on file (NIC change, D6b).
    'GET  /register/verify' => ['AuthenticationController', 'claimForm'],
    'POST /register/verify' => ['AuthenticationController', 'claim'],
    'GET  /register'        => ['AuthenticationController', 'registerForm'],
    'POST /register'        => ['AuthenticationController', 'register'],

    // Forgot password: step 1 NIC + mobile, step 2 code + new password (D9).
    'GET  /forgot-password/verify' => ['AuthenticationController', 'resetForm'],
    'POST /forgot-password/verify' => ['AuthenticationController', 'resetPassword'],
    'GET  /forgot-password'        => ['AuthenticationController', 'forgotForm'],
    'POST /forgot-password'        => ['AuthenticationController', 'forgot'],

    // The OLD email reset link: no longer used, sent to the new step 1.
    'GET  /reset-password'  => ['AuthenticationController', 'oldResetLink'],
    'POST /reset-password'  => ['AuthenticationController', 'oldResetLink'],
    'POST /logout'          => ['AuthenticationController', 'logout'],

    // Forced change of a temporary password (NIC login change, D7).
    'GET  /change-password' => ['AuthenticationController', 'changePasswordForm'],
    'POST /change-password' => ['AuthenticationController', 'changePassword'],

];
