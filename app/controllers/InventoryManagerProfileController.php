<?php
/**
 * InventoryManagerProfileController - the signed-in Inventory Manager's
 * own account.
 *
 *   index()            show the profile and password forms
 *   update()           POST: save name, email, phone
 *   changePassword()   POST: check the current password, save a new one
 *
 * The SQL is in the shared User model (updateProfile, changePassword), so
 * the other roles' profile screens can use the same methods later.
 */
class InventoryManagerProfileController extends InventoryManagerBaseController
{
    /** GET /InventoryManager/profile */
    public function index(): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $this->showPage([], [], []);
    }

    /** POST /InventoryManager/profile */
    public function update(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $userId = (int) Session::id();
        $users  = new User();
        $data   = [
            'full_name' => $this->text('full_name'),
            'email'     => $this->text('email'),
            'phone'     => $this->text('phone'),
        ];
        $errors = [];

        if ($data['full_name'] === '') {
            $errors['full_name'] = 'Full name is required.';
        }
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address.';
        } elseif ($users->emailTakenByOther($data['email'], $userId)) {
            $errors['email'] = 'Another account already uses this email address.';
        }
        if (!preg_match('/^\+?[0-9 ()-]{7,20}$/', $data['phone'])) {
            $errors['phone'] = 'Enter a phone number using digits, spaces, + or -.';
        }
        // Lengths must fit the users columns (strict SQL mode rejects longer values).
        foreach (User::MAX_LENGTHS as $field => $max) {
            if (!isset($errors[$field]) && mb_strlen($data[$field]) > $max) {
                $errors[$field] = 'Must be ' . $max . ' characters or fewer.';
            }
        }

        if ($errors) {
            $this->showPage($data, $errors, []);
            return;
        }

        $users->updateProfile($userId, $data['full_name'], $data['email'], $data['phone']);

        // Keep the session copy in step, so the topbar shows the new name at once.
        Session::set('name', $data['full_name']);
        Session::set('email', strtolower($data['email']));
        Session::set('phone', $data['phone']);

        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_USER_MANAGEMENT,
            'Updated own profile (name, email, phone)');

        $this->flash('success', 'Your profile was saved.');
        $this->redirect('/InventoryManager/profile');
    }

    /** POST /InventoryManager/profile/password */
    public function changePassword(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        // Never trim passwords: spaces can be part of them.
        $current = (string) ($_POST['current_password'] ?? '');
        $new     = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        $errors  = [];

        if ($current === '') {
            $errors['current_password'] = 'Enter your current password.';
        }
        if (strlen($new) < 8) {
            $errors['new_password'] = 'The new password must be at least 8 characters.';
        } elseif ($new === $current) {
            $errors['new_password'] = 'The new password must be different from the current one.';
        }
        if ($confirm !== $new) {
            $errors['confirm_password'] = 'The two new passwords do not match.';
        }

        if (!$errors && !(new User())->changePassword((int) Session::id(), $current, $new)) {
            $errors['current_password'] = 'Your current password is not correct.';
        }

        if ($errors) {
            $this->showPage([], [], $errors);
            return;
        }

        // The password itself is never written to the log.
        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_USER_MANAGEMENT, 'Changed own password');

        $this->flash('success', 'Your password was changed.');
        $this->redirect('/InventoryManager/profile');
    }

    /**
     * $old = profile values to re-fill after an error (empty = load from the
     * database), $profileErrors and $passwordErrors = messages per field.
     */
    private function showPage(array $old, array $profileErrors, array $passwordErrors): void
    {
        $account = (new User())->findById((int) Session::id());

        $this->render('profile/index', [
            'profile'         => $old ?: [
                'full_name' => $account['full_name'],
                'email'     => $account['email'],
                'phone'     => $account['phone'],
            ],
            'account'         => $account,
            'profile_errors'  => $profileErrors,
            'password_errors' => $passwordErrors,
            'page_title'      => 'Profile',
            'active_page'     => 'profile',
            'page_css'        => 'profile.css',
        ]);
    }
}
