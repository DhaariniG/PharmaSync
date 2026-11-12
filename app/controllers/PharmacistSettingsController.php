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

        // The rules are shared by all five profile pages (User::saveOwnProfile).
        // There is no NIC here: a "nic" field in the POST is simply ignored.
        $result = (new User())->saveOwnProfile((int) Session::id(), $this->text('full_name'), $this->text('phone'),
            $this->text('email'), (string) ($_POST['current_password'] ?? ''));

        if ($result['errors']) {
            $this->flash('error', reset($result['errors']));   // this page shows one message
            $this->redirect('/pharmacist/settings');
        }

        // Keep the session copy in step, so the top bar shows the new name at once.
        Session::set('name', $result['saved']['full_name']);
        Session::set('email', $result['saved']['email']);
        Session::set('phone', $result['saved']['phone']);

        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_USER_MANAGEMENT,
            'Pharmacist updated own profile (name, mobile, email)' . ($result['mobile_changed'] ? ', mobile changed' : ''));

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
