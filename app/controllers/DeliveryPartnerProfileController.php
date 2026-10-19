<?php
/**
 * DeliveryPartnerProfileController - the partner's own profile.
 *
 *   index()           GET  /deliveryPartner/profile            account + vehicle (read only)
 *   edit()            GET  /deliveryPartner/profile/edit       edit form + change password form
 *   update()          POST /deliveryPartner/profile            name, email, phone (users)
 *   changePassword()  POST /deliveryPartner/profile/password   current password required
 *
 * Uses the shared User model (updateProfile, changePassword), the same as
 * the Pharmacist, Admin, Inventory Manager and Customer profile pages.
 * The vehicle details are set by the Admin and shown read only.
 */
class DeliveryPartnerProfileController extends DeliveryPartnerBaseController
{
    private const PASSWORD_MIN = 8;

    public function index(): void
    {
        $this->requireRole(Status::ROLE_DELIVERY_PARTNER);

        $userId = (int) Session::id();

        $this->render('profile.index', [
            'account'     => $this->account($userId),
            'vehicle'     => (new DeliveryPartnerProfile())->find($userId),
            'page_title'  => 'Profile',
            'active_page' => 'profile',
        ]);
    }

    public function edit(): void
    {
        $this->requireRole(Status::ROLE_DELIVERY_PARTNER);

        $this->render('edit-profile.index', [
            'account'     => $this->account((int) Session::id()),
            'page_title'  => 'Edit Profile',
            'active_page' => 'profile',
        ]);
    }

    public function update(): void
    {
        $this->requireRole(Status::ROLE_DELIVERY_PARTNER);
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
            $this->redirect('/deliveryPartner/profile/edit');
        }

        $users->updateProfile($userId, $data['full_name'], $data['email'], $data['phone']);

        // Keep the session copy in step, so the top bar shows the new name at once.
        Session::set('name', $data['full_name']);
        Session::set('email', strtolower($data['email']));
        Session::set('phone', $data['phone']);

        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_USER_MANAGEMENT,
            'Delivery Partner updated own profile (name, email, phone)');

        $this->flash('success', 'Your profile was saved.');
        $this->redirect('/deliveryPartner/profile');
    }

    public function changePassword(): void
    {
        $this->requireRole(Status::ROLE_DELIVERY_PARTNER);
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
            $this->redirect('/deliveryPartner/profile/edit');
        }

        session_regenerate_id(true);
        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_USER_MANAGEMENT, 'Delivery Partner changed own password');

        $this->flash('success', 'Your password was changed.');
        $this->redirect('/deliveryPartner/profile');
    }

    /* ------------------------------------------------------------------ */

    /** My users row; a missing row is an error page, never an empty form. */
    private function account(int $userId): array
    {
        $account = (new User())->findById($userId);
        if ($account === null) {
            $this->notFound();
        }
        return $account;
    }
}
