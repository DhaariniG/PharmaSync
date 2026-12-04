<?php
/**
 * AuthenticationController - login, registration, forgot password, logout.
 *
 * Login and registration logic is ported from the group's Auth controller
 * (feature/Pharmacist branch) and fitted to this scaffold: Router instead of
 * App, _csrf on every POST, rows as arrays, and the one-array session user
 * that every module already reads.
 *
 * NIC login change (docs/NIC_CHANGE_PLAN.md):
 *   - 5A: log in with the NIC (old or new form) + password; every failure
 *     says "Invalid NIC or password."; a temporary password is changed on
 *     /change-password first.
 *   - 5B: register with NIC + mobile (or claim a counter record with a
 *     one-time code sent to the mobile on file); forgot password with
 *     NIC + mobile + one-time code. Codes are never logged or shown here:
 *     the demo "SMS" is a row in sms_outbox (Admin > SMS inbox).
 * The old email reset (PHPMailer, password_resets) is no longer used;
 * Mailer.php and the table are kept on purpose (decision C2).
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
    private const LOGIN_FAILED = 'Invalid NIC or password. After 5 wrong attempts, logging in is paused for 15 minutes.';

    /** The one password rule (register, claim, reset, forced change). */
    private const PASSWORD_MIN = 8;

    /**
     * Register, case b (D6b): the NIC has an account already, or is not an
     * active Customer record. One neutral message: it does not say which.
     */
    private const REGISTER_REFUSED = 'This NIC cannot be registered. If you already have an account, log in or use Forgot password.';

    /** Every failed code check: wrong, expired, used or locked (D9). */
    private const CODE_FAILED = 'Invalid or expired code.';

    /** Forgot password step 1 ALWAYS says this, match or not (D9). */
    private const RESET_SENT = 'If the details match, a code has been sent to the mobile number on file.';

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

        // 3. Too many recent failures for this account or this computer?
        //    Checked after password_verify, so the time taken stays the same.
        $attempts = new LoginAttempt();
        $ip       = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $userId   = $user !== null ? (int) $user['user_id'] : null;
        $blocked  = $attempts->isBlocked($userId, $ip);

        // 4. Every condition for a successful login, in one place.
        $isWalkIn = $user !== null && (int) $user['is_walk_in'] === 1;
        $isActive = $user !== null && $user['status'] === Status::USER_ACTIVE;
        $canLogIn = $user !== null && $hash !== null && $valid && !$isWalkIn && $isActive && !$blocked;

        if (!$canLogIn) {
            $attempts->recordFailure($userId, $ip);
            // Only a known, real person can be audited (audit_log.user_id is
            // required). The reason goes to the audit log for the Admin, never
            // to the screen, and the typed NIC is never written down.
            if ($user !== null && !$isWalkIn) {
                if ($blocked) {
                    $reason = 'too many failed attempts (paused for ' . LoginAttempt::WINDOW_MINUTES . ' minutes)';
                } elseif ($hash === null) {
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

        $attempts->clearFor((int) $user['user_id']);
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
     *
     * NIC login change (D6b, Stage 5B). The NIC decides what happens:
     *   a) the NIC is not in the table          -> create a new Customer account
     *   b) the NIC already has an account, or is not an active Customer
     *                                           -> ONE neutral message, nothing made
     *   c) the NIC is an active Customer RECORD WITHOUT a password (made at
     *      the counter) -> "claim" it: a one-time code goes to the mobile
     *      ON FILE (never the typed one), so only the person holding that
     *      phone can set the password. The typed name and mobile are NOT used.
     * ================================================================== */

    public function registerForm(): void
    {
        if (Session::isLoggedIn()) {
            $this->redirectToDashboard();
        }

        $this->showAuthPage('register');
    }

    /** POST /authentication/register */
    public function register(): void
    {
        $this->verifyCsrf();

        $fullName = $this->text('full_name');
        $typedNic = $this->text('nic');
        $nic      = Nic::normalize($typedNic);
        $mobile   = Mobile::normalize($this->text('phone'));
        $email    = strtolower($this->text('email'));
        $password = (string) ($_POST['password'] ?? '');            // never trim a password
        $confirm  = (string) ($_POST['password_confirm'] ?? '');

        // 1. Check every field; the first problem is shown.
        $error = null;
        if (mb_strlen($fullName) < 3 || mb_strlen($fullName) > 150) {
            $error = 'Enter your full name (3 to 150 characters).';
        } elseif ($nic === null) {
            $error = Nic::error($typedNic);                         // a short reason, e.g. "The day number ..."
        } elseif ($mobile === null) {
            $error = 'Enter a valid mobile number, e.g. 077 123 4567.';
        } elseif ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150)) {
            $error = 'Enter a valid email address, or leave it empty.';
        } else {
            $error = $this->passwordError($password, $confirm);
        }

        if ($error !== null) {
            $this->backTo('register', $error);
        }

        $users    = new User();
        $existing = $users->findByNic($nic);

        // 2. Case c: a counter record waiting to be claimed (this method stops here).
        if ($existing !== null && $this->isClaimable($existing)) {
            $this->startClaim($existing);
        }

        // 3. Case b: any other row with this NIC. One neutral message.
        if ($existing !== null) {
            $this->backTo('register', self::REGISTER_REFUSED);
        }

        // 4. Case a: a new NIC. The optional email must not belong to anyone else.
        if ($email !== '' && $users->emailExists($email)) {
            $this->backTo('register', 'Another account already uses this email address.');
        }

        $newId = $users->registerCustomer([
            'full_name' => $fullName,
            'nic'       => $nic,
            'phone'     => $mobile,
            'email'     => $email !== '' ? $email : null,   // NULL, never '' (email is UNIQUE)
            'password'  => $password,
        ]);

        if (!$newId) {
            $this->backTo('register', 'Something went wrong while creating your account. Please try again.');
        }

        (new AuditLog())->record(Status::ACTION_CREATE, Status::MODULE_USER_MANAGEMENT,
            'Registered a customer account (self-registration)', $newId);

        Session::flash('success', 'Account created. You can now log in with your NIC.');
        $this->redirect('/' . AUTH_SLUG . '/login');
    }

    /** GET /authentication/register/verify - enter the code to claim a counter record. */
    public function claimForm(): void
    {
        $pending = $this->pending('pending_claim');

        if ($pending === null) {
            Session::flash('error', 'Your request has expired. Please register again.');
            $this->redirect('/' . AUTH_SLUG . '/register');
        }

        $this->renderBare('register-verify', [
            'masked_mobile' => $pending['masked_mobile'],
            'flash'         => Session::takeFlash(),
        ]);
    }

    /** POST /authentication/register/verify */
    public function claim(): void
    {
        $this->verifyCsrf();

        $pending = $this->pending('pending_claim');
        if ($pending === null) {
            Session::flash('error', 'Your request has expired. Please register again.');
            $this->redirect('/' . AUTH_SLUG . '/register');
        }

        $back     = '/' . AUTH_SLUG . '/register/verify';
        $password = (string) ($_POST['password'] ?? '');
        $error    = $this->passwordError($password, (string) ($_POST['password_confirm'] ?? ''));

        // The password is checked first, so a typo there does not use up a code try.
        if ($error !== null) {
            Session::flash('error', $error);
            $this->redirect($back);
        }

        $userId  = (int) $pending['user_id'];
        $outcome = (new OtpCode())->verify($userId, Status::OTP_CLAIM_ACCOUNT, $this->text('code'));

        // claimAccount() only sets a password on a record that still has none,
        // so the same record can never be claimed twice.
        if ($outcome !== OtpCode::OK || !(new User())->claimAccount($userId, $password)) {
            Session::flash('error', self::CODE_FAILED);
            $this->redirect($back);
        }

        unset($_SESSION['pending_claim']);
        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_USER_MANAGEMENT,
            'Claimed online access (self-registration with a one-time code)', $userId);

        Session::flash('success', 'Online access is ready. Log in with your NIC and your new password.');
        $this->redirect('/' . AUTH_SLUG . '/login');
    }

    /* ==================================================================
     * Forgot password: NIC + mobile, then a one-time code (D9, Stage 5B)
     *
     * Step 1 ALWAYS says the same thing and ALWAYS goes to step 2, so the
     * page never tells a stranger whether a NIC exists or which mobile it
     * has. A code is only made and "sent" when everything matches.
     * ================================================================== */

    /** GET /authentication/forgot-password - step 1 */
    public function forgotForm(): void
    {
        if (Session::isLoggedIn()) {
            $this->redirectToDashboard();
        }

        $this->renderBare('forgot-password', ['flash' => Session::takeFlash()]);
    }

    /** POST /authentication/forgot-password */
    public function forgot(): void
    {
        $this->verifyCsrf();

        $typedNic = $this->text('nic');
        $nic      = Nic::normalize($typedNic);
        $mobile   = Mobile::normalize($this->text('phone'));
        $user     = $nic !== null ? (new User())->findByNic($nic) : null;

        // Only a real, active account whose mobile ON FILE is the one typed.
        if ($user !== null && $this->canResetPassword($user) && $mobile !== null && $mobile === $user['phone']) {
            $result = (new OtpCode())->issue((int) $user['user_id'], Status::OTP_RESET_PASSWORD);

            if ($result['ok']) {
                (new SmsOutbox())->queue($user['phone'],
                    'PharmaSync: your code to reset your password is ' . $result['code']
                    . '. It expires in ' . OtpCode::EXPIRY_MINUTES . ' minutes. Do not share it.',
                    Status::OTP_RESET_PASSWORD);
                (new AuditLog())->record(Status::ACTION_OTHER, Status::MODULE_AUTHENTICATION,
                    'Password reset: code sent to the mobile on file', (int) $user['user_id']);
            }
            // Asked again within 60 seconds: no new code, and nothing on the
            // page changes, so the cooldown does not reveal a match either.
        }

        // Step 2 needs to know which NIC; it shows it masked.
        $_SESSION['pending_reset'] = [
            'nic'        => $nic ?? mb_substr($typedNic, 0, 20),
            'expires_at' => time() + OtpCode::EXPIRY_MINUTES * 60,
        ];

        Session::flash('success', self::RESET_SENT);
        $this->redirect('/' . AUTH_SLUG . '/forgot-password/verify');
    }

    /** GET /authentication/forgot-password/verify - step 2 */
    public function resetForm(): void
    {
        $pending = $this->pending('pending_reset');

        if ($pending === null) {
            Session::flash('error', 'Your request has expired. Please start again.');
            $this->redirect('/' . AUTH_SLUG . '/forgot-password');
        }

        $this->renderBare('reset-password', [
            'masked_nic' => Nic::mask($pending['nic']),
            'flash'      => Session::takeFlash(),
        ]);
    }

    /** POST /authentication/forgot-password/verify */
    public function resetPassword(): void
    {
        $this->verifyCsrf();

        $pending = $this->pending('pending_reset');
        if ($pending === null) {
            Session::flash('error', 'Your request has expired. Please start again.');
            $this->redirect('/' . AUTH_SLUG . '/forgot-password');
        }

        $back     = '/' . AUTH_SLUG . '/forgot-password/verify';
        $password = (string) ($_POST['password'] ?? '');
        $error    = $this->passwordError($password, (string) ($_POST['password_confirm'] ?? ''));

        if ($error !== null) {
            Session::flash('error', $error);
            $this->redirect($back);
        }

        $users = new User();
        $nic   = Nic::normalize($pending['nic']);
        $user  = $nic !== null ? $users->findByNic($nic) : null;

        if ($user === null || !$this->canResetPassword($user)) {
            // No such account: no code can be right. The dummy check keeps
            // the time the same as a real code check.
            password_verify($this->text('code'), self::DUMMY_HASH);
            $outcome = OtpCode::INVALID;
        } else {
            $outcome = (new OtpCode())->verify((int) $user['user_id'], Status::OTP_RESET_PASSWORD, $this->text('code'));
        }

        // Wrong, expired, used or locked: one message for all of them.
        if ($outcome !== OtpCode::OK) {
            Session::flash('error', self::CODE_FAILED);
            $this->redirect($back);
        }

        $users->setNewPasswordAndClearFlag((int) $user['user_id'], $password);
        unset($_SESSION['pending_reset']);
        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_AUTHENTICATION,
            'Reset password with a one-time code', (int) $user['user_id']);

        Session::flash('success', 'Your password has been reset. Log in with your NIC and your new password.');
        $this->redirect('/' . AUTH_SLUG . '/login');
    }

    /**
     * GET and POST /authentication/reset-password - the OLD email reset link.
     * That flow is gone (D9); old links in mailboxes land on the new step 1.
     */
    public function oldResetLink(): void
    {
        Session::flash('error', 'Password reset now uses your NIC and mobile number.');
        $this->redirect('/' . AUTH_SLUG . '/forgot-password');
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
        $this->requireAuth();
        $this->verifyCsrf();

        if (!Session::mustChangePassword()) {
            $this->redirectToDashboard();
        }

        // Never trim passwords: spaces can be part of them.
        $new     = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');
        $userId  = (int) Session::id();
        $users   = new User();

        // The same rules as registration: at least 8 characters, typed twice.
        $error = $this->passwordError($new, $confirm);
        if ($error === null && $users->isCurrentPassword($userId, $new)) {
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
     * The one password rule, used by register, claim, reset and the forced
     * change: at least 8 characters and typed the same twice. Returns the
     * message to show, or null when the password is fine.
     */
    private function passwordError(string $password, string $confirm): ?string
    {
        if (mb_strlen($password) < self::PASSWORD_MIN) {
            return 'The password must be at least ' . self::PASSWORD_MIN . ' characters.';
        }
        if ($password !== $confirm) {
            return 'The two passwords do not match.';
        }
        return null;
    }

    /**
     * Register case c: an active Customer record made at the counter, with
     * no password yet and a mobile number on file to send the code to.
     */
    private function isClaimable(array $user): bool
    {
        return $user['password_hash'] === null
            && (int) $user['is_walk_in'] === 0
            && $user['role'] === Status::ROLE_CUSTOMER
            && $user['status'] === Status::USER_ACTIVE
            && Mobile::normalize((string) $user['phone']) !== null;
    }

    /**
     * Register case c: send a claim code to the mobile ON FILE, remember the
     * claim in the session for 10 minutes, and go to the code page. Nothing
     * typed on the register form (name, mobile, email) is used.
     */
    private function startClaim(array $user): void
    {
        $userId = (int) $user['user_id'];
        $result = (new OtpCode())->issue($userId, Status::OTP_CLAIM_ACCOUNT);

        if ($result['ok']) {
            (new SmsOutbox())->queue($user['phone'],
                'PharmaSync: your code to set up online access is ' . $result['code']
                . '. It expires in ' . OtpCode::EXPIRY_MINUTES . ' minutes. Do not share it.',
                Status::OTP_CLAIM_ACCOUNT);
            (new AuditLog())->record(Status::ACTION_OTHER, Status::MODULE_AUTHENTICATION,
                'Online access claim: code sent to the mobile on file', $userId);
        } else {
            // A code was sent less than 60 seconds ago; that code still works.
            Session::flash('error', 'A code was sent a moment ago. Please wait '
                . $result['wait_seconds'] . ' seconds before asking for a new one.');
        }

        $_SESSION['pending_claim'] = [
            'user_id'       => $userId,
            'masked_mobile' => Mobile::mask((string) $user['phone']),
            'expires_at'    => time() + OtpCode::EXPIRY_MINUTES * 60,
        ];

        $this->redirect('/' . AUTH_SLUG . '/register/verify');
    }

    /** Forgot password: only a real, active account with a password may reset it. */
    private function canResetPassword(array $user): bool
    {
        return $user['password_hash'] !== null
            && (int) $user['is_walk_in'] === 0
            && $user['status'] === Status::USER_ACTIVE;
    }

    /**
     * A pending claim or reset from the session ('pending_claim' or
     * 'pending_reset'), or null when there is none or its 10 minutes are
     * over (then it is removed).
     */
    private function pending(string $key): ?array
    {
        $pending = $_SESSION[$key] ?? null;

        if (!is_array($pending) || ($pending['expires_at'] ?? 0) < time()) {
            unset($_SESSION[$key]);
            return null;
        }
        return $pending;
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
