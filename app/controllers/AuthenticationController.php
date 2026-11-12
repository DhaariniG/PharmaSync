<?php
/**
 * AuthenticationController - login, registration, forgot password, logout.
 *
 * Login and registration logic is ported from the group's Auth controller
 * (feature/Pharmacist branch) and fitted to this scaffold: Router instead of
 * App, _csrf on every POST, rows as arrays, and the one-array session user
 * that every module already reads.
 *
 * NIC login change (docs/NIC_CHANGE_PLAN.md, Stage 5A): log in with the NIC
 * (old or new form) + password; every failure says "Invalid NIC or
 * password."; a temporary password is changed on /change-password first.
 * (Registration and forgot-password still use email until Stage 5B.)
 *
 * The rest of the project depends on exactly two things from this file:
 *   1. Session::login($user) receives an array with at least id, role, name.
 *   2. Session::logout() is called on the way out.
 */
class AuthenticationController extends Controller
{
    protected string $viewBase = 'authentication';

    /**
     * A real bcrypt hash of a random string. Checked when the NIC is not
     * found (or has no password), so every failed login takes as long as a
     * wrong password and the response time does not reveal which NICs have
     * accounts.
     */
    private const DUMMY_HASH = '$2y$10$MMVvXYQtL5DE.cfYikzJ4OwMQcYnbTakR8t/6wKPwNNC37HztbxIW';

    /**
     * The ONE message for every failed login (D8): bad NIC format, unknown
     * NIC, a record without a password, wrong password, deactivated account
     * or the Walk-in row. One message means the page never tells a stranger
     * which NICs exist or which part was wrong.
     */
    private const LOGIN_FAILED = 'Invalid NIC or password.';

    /** The same minimum as registration ('min:8' in register()). */
    private const PASSWORD_MIN = 8;

    /* ==================================================================
     * Login
     * ================================================================== */

    public function loginForm(): void
    {
        if (Session::isLoggedIn()) {
            $this->redirectToDashboard();
        }

        $this->showAuthPage('login');
    }

    /**
     * POST /authentication/login - log in with NIC + password (D1, D8).
     *
     * Every failure ends in loginFailed(): the same message, the same
     * redirect, and the typed NIC is NOT put back in the form, so the
     * failure page is the same whatever went wrong.
     */
    public function login(): void
    {
        $this->verifyCsrf();

        $userModel = new User();
        $password  = (string) ($_POST['password'] ?? '');   // never trim a password

        // 1. Old (9 digits + V/X) or new (12 digits) form -> 12 digits.
        //    null = not a valid NIC; we still carry on to the dummy check.
        $nic  = Nic::normalize($this->text('nic'));
        $user = $nic !== null ? $userModel->findByNic($nic) : null;

        // 2. ALWAYS run password_verify exactly once. With no user, or a
        //    record without a password (NULL hash), check against the dummy
        //    hash, so the time taken never shows which case it was.
        $hash  = $user['password_hash'] ?? null;
        $valid = password_verify($password, $hash ?? self::DUMMY_HASH);

        // 3. Every condition for a successful login, in one place.
        $isWalkIn = $user !== null && (int) $user['is_walk_in'] === 1;
        $isActive = $user !== null && $user['status'] === Status::USER_ACTIVE;
        $canLogIn = $user !== null && $hash !== null && $valid && !$isWalkIn && $isActive;

        if (!$canLogIn) {
            // Only a known, real person can be audited (audit_log.user_id is
            // required). The reason goes to the audit log for the Admin, never
            // to the screen, and the typed NIC is never written down.
            if ($user !== null && !$isWalkIn) {
                if ($hash === null) {
                    $reason = 'no password set';
                } elseif (!$valid) {
                    $reason = 'wrong password';
                } else {
                    $reason = 'account is ' . $user['status'];
                }
                (new AuditLog())->record(Status::ACTION_OTHER, Status::MODULE_AUTHENTICATION,
                    'Failed login: ' . $reason, (int) $user['user_id']);
            }
            $this->loginFailed();
        }

        Session::login(User::toSessionUser($user));
        $userModel->recordLogin((int) $user['user_id']);
        (new AuditLog())->record(Status::ACTION_LOGIN, Status::MODULE_AUTHENTICATION, 'Logged in');

        // A temporary password must be changed before anything else (D7).
        if (Session::mustChangePassword()) {
            $this->redirect('/' . AUTH_SLUG . '/change-password');
        }

        // Send them back to the page they originally asked for, if it was
        // one of their own pages. requireAuth() stores it.
        $back = $_SESSION['redirect_after_login'] ?? null;
        unset($_SESSION['redirect_after_login']);

        if ($back && $this->isOwnRolePath($back)) {
            header('Location: ' . $back);
            exit;
        }

        $this->redirectToDashboard();
    }

    /* ==================================================================
     * Registration (customers only - staff accounts are made by Admin)
     * ================================================================== */

    public function registerForm(): void
    {
        if (Session::isLoggedIn()) {
            $this->redirectToDashboard();
        }

        $this->showAuthPage('register');
    }

    public function register(): void
    {
        $this->verifyCsrf();

        $errors = $this->validate($_POST, [
            'full_name'        => 'required|min:3|max:150',
            'phone'            => 'required|min:10|max:20',
            'email'            => 'required|email|max:150',
            'password'         => 'required|min:8',
            'password_confirm' => 'required|match:password',
        ]);

        if (isset($errors['password_confirm']) && $this->text('password_confirm') !== '') {
            $errors['password_confirm'] = 'The two passwords do not match.';
        }

        if (!isset($errors['phone']) && !preg_match('/^\+?[0-9 ]{10,20}$/', $this->text('phone'))) {
            $errors['phone'] = 'Enter a valid phone number, e.g. 077 1234567.';
        }

        if ($errors) {
            $this->backTo('register', reset($errors));
        }

        $userModel = new User();

        if ($userModel->emailExists($this->text('email'))) {
            $this->backTo('register', 'An account with that email already exists. Try logging in.');
        }

        $newId = $userModel->registerCustomer([
            'full_name' => $this->text('full_name'),
            'email'     => $this->text('email'),
            'phone'     => $this->text('phone'),
            'password'  => (string) $_POST['password'],
        ]);

        if (!$newId) {
            $this->backTo('register', 'Something went wrong while creating your account. Please try again.');
        }

        Session::flash('success', 'Account created. You can now log in.');
        Session::keepOld(['email' => $this->text('email')]);
        $this->redirect('/' . AUTH_SLUG . '/login');
    }

   /* ==================================================================
     * Forgot & Reset Password
     * ================================================================== */

    public function forgotForm(): void
    {
        $this->renderBare('forgot-password', [
            'flash' => Session::takeFlash(),
            'old'   => Session::takeOld(),
        ]);
    }

    public function forgot(): void
    {
        $this->verifyCsrf();

        $errors = $this->validate($_POST, ['email' => 'required|email']);
        if ($errors) {
            Session::flash('error', reset($errors));
            Session::keepOld($_POST);
            $this->redirect('/' . AUTH_SLUG . '/forgot-password');
        }

        $email     = $this->text('email');
        $userModel = new User();
        $user      = $userModel->findByEmail($email);

        if ($user) {
            $token     = bin2hex(random_bytes(32));
            $expiresAt = date('Y-m-d H:i:s', strtotime('+1 hour'));

            // Store reset token
            $userModel->createPasswordResetToken($email, $token, $expiresAt);

            // Build full URL
            $resetUrl = url('/' . AUTH_SLUG . '/reset-password?token=' . $token);

            // Send Email using Mailer. Never let a mail failure reveal
            // whether this email has an account - the same success message
            // is shown either way, further down.
            $sent = Mailer::sendPasswordReset(
                $email,
                $user['full_name'] ?? $user['name'] ?? 'User',
                $resetUrl
            );

            if (!$sent) {
                error_log('AuthenticationController::forgot - failed to send password reset email to ' . $email);
            }
        }

        Session::flash('success', 'If an account exists for that email, a password reset link has been sent.');
        $this->redirect('/' . AUTH_SLUG . '/login');
    }

    public function resetForm(): void
    {
        $token = trim($_GET['token'] ?? '');

        if (!$token) {
            Session::flash('error', 'Invalid password reset link.');
            $this->redirect('/' . AUTH_SLUG . '/login');
        }

        $this->renderBare('reset-password', [
            'token' => $token,
            'flash' => Session::takeFlash(),
            'old'   => Session::takeOld(),
        ]);
    }

    public function resetPassword(): void
    {
        $this->verifyCsrf();

        $errors = $this->validate($_POST, [
            'token'            => 'required',
            'password'         => 'required|min:8',
            'password_confirm' => 'required|match:password',
        ]);

        $token = $this->text('token');

        if ($errors) {
            Session::flash('error', reset($errors));
            $this->redirect('/' . AUTH_SLUG . '/reset-password?token=' . urlencode($token));
        }

        $userModel = new User();
        $reset     = $userModel->findPasswordResetToken($token);

        if (!$reset) {
            Session::flash('error', 'This password reset link is invalid or has expired.');
            $this->redirect('/' . AUTH_SLUG . '/forgot-password');
        }

        $newPasswordHash = password_hash($_POST['password'], PASSWORD_BCRYPT);
        $userModel->updatePasswordByEmail($reset['email'], $newPasswordHash);

        Session::flash('success', 'Password updated successfully! You can now log in.');
        $this->redirect('/' . AUTH_SLUG . '/login');
    }

    /* ==================================================================
     * Forced password change (D7)
     *
     * A user whose password is temporary (must_change_password = 1) is sent
     * here by Controller::__construct() from every other page. This page
     * itself is reachable because AuthenticationController is exempt.
     * ================================================================== */

    /** GET /authentication/change-password */
    public function changePasswordForm(): void
    {
        $this->requireAuth();

        // Nothing to force: an ordinary password change is on the Profile page.
        if (!Session::mustChangePassword()) {
            $this->redirectToDashboard();
        }

        $this->renderBare('change-password', ['flash' => Session::takeFlash()]);
    }

    /** POST /authentication/change-password */
    public function changePassword(): void
    {
        $this->verifyCsrf();
        $this->requireAuth();

        if (!Session::mustChangePassword()) {
            $this->redirectToDashboard();
        }

        // Never trim passwords: spaces can be part of them.
        $new     = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');
        $userId  = (int) Session::id();
        $users   = new User();

        // The same rules as registration: at least 8 characters, typed twice.
        $error = null;
        if (mb_strlen($new) < self::PASSWORD_MIN) {
            $error = 'The new password must be at least ' . self::PASSWORD_MIN . ' characters.';
        } elseif ($new !== $confirm) {
            $error = 'The two passwords do not match.';
        } elseif ($users->isCurrentPassword($userId, $new)) {
            // The temporary password was seen by someone else (the pharmacist
            // or the Admin), so keeping it would defeat the point.
            $error = 'Choose a new password that is different from the temporary one.';
        }

        if ($error !== null) {
            Session::flash('error', $error);
            $this->redirect('/' . AUTH_SLUG . '/change-password');
        }

        $users->setNewPasswordAndClearFlag($userId, $new);
        Session::set('must_change_password', false);

        // The audit row says what happened, never the password.
        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_AUTHENTICATION,
            'Changed temporary password (forced change)');

        Session::flash('success', 'Your password has been changed.');
        $this->redirectToDashboard();
    }

    /* ==================================================================
     * Logout
     * ================================================================== */

    public function logout(): void
    {
        $this->verifyCsrf();

        // Record before the session is cleared, while we still know who it is.
        (new AuditLog())->record(Status::ACTION_LOGOUT, Status::MODULE_AUTHENTICATION, 'Logged out');

        Session::logout();

        // Fresh, empty session just to carry the "signed out" message.
        session_id(session_create_id());
        session_start();
        Session::flash('success', 'You have been signed out.');

        $this->redirect('/' . AUTH_SLUG . '/login');
    }

    /* ==================================================================
     * Helpers
     * ================================================================== */

    /** Render the login/register page with the right tab open. */
    private function showAuthPage(string $mode): void
    {
        $this->renderBare('login', [
            'mode'  => $mode,
            'flash' => Session::takeFlash(),
            'old'   => Session::takeOld(),
        ]);
    }

    /**
     * Every failed login ends here: the ONE message (D8) and back to the
     * login page. Unlike backTo(), the typed NIC is NOT kept: the page that
     * follows must look exactly the same whatever was typed.
     */
    private function loginFailed(): void
    {
        Session::flash('error', self::LOGIN_FAILED);
        $this->redirect('/' . AUTH_SLUG . '/login');
    }

    /** Flash an error, keep what they typed (minus passwords) and go back. */
    private function backTo(string $mode, string $message): void
    {
        Session::flash('error', $message);
        Session::keepOld($_POST);
        $this->redirect('/' . AUTH_SLUG . '/' . $mode);
    }

    /** True if $path is inside the signed-in user's own role area. */
    private function isOwnRolePath(string $path): bool
    {
        $slug = Session::roleSlug();
        if (!$slug || !str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return false;
        }

        $prefix = parse_url(url('/' . $slug), PHP_URL_PATH);
        return stripos($path, $prefix . '/') === 0 || strcasecmp(rtrim($path, '/'), $prefix) === 0;
    }
}
