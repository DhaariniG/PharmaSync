<?php
/**
 * PharmacistSettingsController - the pharmacist's own profile.
 *
 *   index()           GET  /pharmacist/settings
 *   update()          POST /pharmacist/settings/profile    name, email, phone (users)
 *   changePassword()  POST /pharmacist/settings/password   current password required
 *
 * Uses the shared User model (updateProfile, changePassword), the same as
 * the Admin, Inventory Manager and Customer profile pages. The licence
 * number is shown read only (set by the Admin).
 */
class PharmacistSettingsController extends PharmacistBaseController
{
    private const PASSWORD_MIN = 8;

    public function index(): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);

        $userId = (int) Session::id();

        $this->render('settings.index', [
            'account'     => (new User())->findById($userId) ?? [],
            'license'     => (new PharmacistProfile())->licenseNumber($userId),
            'page_title'  => 'Profile & Settings',
            'active_page' => 'settings',
            'page_css'    => 'settings.css',
        ]);
    }

    public function update(): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);
        $this->verifyCsrf();

        $userId = (int) Session::id();
        $users  = new User();
        $data   = [
            'full_name' => $this->text('full_name'),
            'email'     => $this->text('email'),
            'phone'     => $this->text('phone'),
        ];

        // Same rules as the other profile pages.
        $error = null;
        if ($data['full_name'] === '') {
            $error = 'Please enter your full name.';
        } elseif (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif ($users->emailTakenByOther($data['email'], $userId)) {
            $error = 'Another account already uses this email address.';
        } elseif (!preg_match('/^\+?[0-9 ()-]{7,20}$/', $data['phone'])) {
            $error = 'Enter a phone number using digits, spaces, + or -.';
        }
        foreach (User::MAX_LENGTHS as $field => $max) {
            if ($error === null && mb_strlen($data[$field]) > $max) {
                $error = ucfirst(str_replace('_', ' ', $field)) . ' must be ' . $max . ' characters or fewer.';
            }
        }
        if ($error !== null) {
            $this->flash('error', $error);
            $this->redirect('/pharmacist/settings');
        }

        $users->updateProfile($userId, $data['full_name'], $data['email'], $data['phone']);

        // Keep the session copy in step, so the top bar shows the new name at once.
        Session::set('name', $data['full_name']);
        Session::set('email', strtolower($data['email']));
        Session::set('phone', $data['phone']);

        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_USER_MANAGEMENT,
            'Pharmacist updated own profile (name, email, phone)');

        $this->flash('success', 'Your profile was saved.');
        $this->redirect('/pharmacist/settings');
    }

    public function changePassword(): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);
        $this->verifyCsrf();

        // Never trim passwords: spaces can be part of them.
        $current = (string) ($_POST['current_password'] ?? '');
        $new     = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        $error = null;
        if ($current === '') {
            $error = 'Please enter your current password.';
        } elseif (strlen($new) < self::PASSWORD_MIN) {
            $error = 'The new password must be at least ' . self::PASSWORD_MIN . ' characters.';
        } elseif ($new === $current) {
            $error = 'The new password must be different from the current one.';
        } elseif ($confirm !== $new) {
            $error = 'The two new passwords do not match.';
        } elseif (!(new User())->changePassword((int) Session::id(), $current, $new)) {
            $error = 'Your current password is not correct.';
        }

        if ($error !== null) {
            $this->flash('error', $error);
            $this->redirect('/pharmacist/settings');
        }

        session_regenerate_id(true);
        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_USER_MANAGEMENT, 'Pharmacist changed own password');

        $this->flash('success', 'Your password was changed.');
        $this->redirect('/pharmacist/settings');
    }
}
