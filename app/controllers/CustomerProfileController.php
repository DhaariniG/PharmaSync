<?php

/**
 * Profile page: personal details, the account holder's health profile,
 * saved addresses, and family profiles.
 *
 * Two entities get the full four CRUD operations here:
 *
 *   Family member   create  addFamilyMember()      POST /customer/profile/add-member
 *                   read    show(), editMember()   GET  /customer/profile[/member/{id}]
 *                   update  updateFamilyMember()   POST /customer/profile/update-member/{id}
 *                   delete  deleteFamilyMember()   POST /customer/profile/delete-member/{id}
 *
 *   Address         create  addAddress()           POST /customer/profile/add-address
 *                   read    show()                 GET  /customer/profile
 *                   update  updateAddress()        POST /customer/profile/update-address/{id}
 *                   delete  deleteAddress()        POST /customer/profile/delete-address/{id}
 *
 * Allergies and chronic conditions are held per family member, so every
 * patient has their own list. addAllergy() and addCondition() are the two
 * shortcuts used by the Health Profile card at the top of the page; they
 * write to the 'Self' member, which is the account holder's own record.
 */
class CustomerProfileController extends Controller
{
    protected string $viewBase = 'customer';

    /** Same rule as sign-up (AuthenticationController: min:8). */
    private const PASSWORD_MIN = 8;

    /* ==================================================================
     * READ
     * ================================================================== */

    public function show(): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);

        $user    = $this->currentUser();
        $userId  = (int) ($user['id'] ?? 0);
        $members = new CustomerFamilyMember();

        $this->render('profile.index', [
            'user'        => $user,
            // Name, email and phone come from the database, not the session.
            'account'     => (new User())->findById($userId) ?? [],
            'settings'    => (new CustomerSettings())->get($userId),
            'addresses'   => (new CustomerAddress())->forUser($userId),
            'members'     => $members->forUser($userId),
            'selfMember'  => $members->accountHolder($userId),
        ]);
    }

    /** One family member, with their own allergies and conditions. */
    public function editMember($id): void
    {
        $this->requireRole(Status::ROLE_CUSTOMER);

        $userId = (int) ($this->currentUser()['id'] ?? 0);
        $member = (new CustomerFamilyMember())->find($userId, (int) $id);

        if (!$member) {
            $this->flash('error', 'That family profile could not be found.');
            $this->redirect('/customer/profile');
            return;
        }

        $this->render('profile.member', [
            'member'     => $member,
            'allergies'  => CustomerFamilyMember::allergiesOf($member),
            'conditions' => CustomerFamilyMember::conditionsOf($member),
        ]);
    }

    /* ==================================================================
     * Account details
     * ================================================================== */

    /** Save name, email and phone to the users row (shared User model). */
    public function update(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_CUSTOMER);

        $userId = (int) Session::id();
        $users  = new User();
        $data   = [
            'full_name' => $this->text('full_name'),
            'email'     => $this->text('email'),
            'phone'     => $this->text('phone'),
        ];

        // Same rules as the Admin and Inventory Manager profile pages.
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
        // Lengths must fit the users columns.
        foreach (User::MAX_LENGTHS as $field => $max) {
            if ($error === null && mb_strlen($data[$field]) > $max) {
                $error = ucfirst(str_replace('_', ' ', $field)) . ' must be ' . $max . ' characters or fewer.';
            }
        }

        if ($error !== null) {
            $this->flash('error', $error);
            $this->redirect('/customer/profile');
        }

        $users->updateProfile($userId, $data['full_name'], $data['email'], $data['phone']);

        // Keep the session copy in step, so the header shows the new name at once.
        Session::set('name', $data['full_name']);
        Session::set('email', strtolower($data['email']));
        Session::set('phone', $data['phone']);

        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_USER_MANAGEMENT,
            'Customer updated own profile (name, email, phone)');

        $this->flash('success', 'Your profile was saved.');
        $this->redirect('/customer/profile');
    }

    /** Change the password: current one required, new one at least 8 characters. */
    public function changePassword(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_CUSTOMER);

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
            $this->redirect('/customer/profile#password');
        }

        // customer_settings remembers when, for the Settings page.
        (new CustomerSettings())->save((int) Session::id(), ['password_changed_at' => date('Y-m-d H:i:s')]);
        session_regenerate_id(true);   // a new session id after a credential change

        // The password itself is never written to the log.
        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_USER_MANAGEMENT, 'Customer changed own password');

        $this->flash('success', 'Your password was changed.');
        $this->redirect('/customer/profile#password');
    }

    /* ==================================================================
     * Family members - CREATE, UPDATE, DELETE
     * ================================================================== */

    /** Add someone the customer orders medicine for (father, child, and so on). */
    public function addFamilyMember(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_CUSTOMER);

        $userId = (int) ($this->currentUser()['id'] ?? 0);
        $name   = $this->text('member_name');

        if ($name === '') {
            $this->flash('error', 'Please enter a name for the family member.');
            $this->redirect('/customer/profile');
            return;
        }

        $member = (new CustomerFamilyMember())->create($userId, [
            'name'          => $name,
            'relationship'  => $this->text('relationship', 'Other'),
            'date_of_birth' => $this->text('date_of_birth'),
            'notes'         => $this->text('notes'),
        ]);

        $this->audit('Added family member ' . $member['name']);
        $this->flash('success', $member['name'] . ' added to your family profiles.');
        $this->redirect('/customer/profile/member/' . (int) $member['id']);
    }

    /** Edit a family member's name, relationship, date of birth or notes. */
    public function updateFamilyMember($id): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_CUSTOMER);

        $userId = (int) ($this->currentUser()['id'] ?? 0);
        $name   = $this->text('member_name');

        if ($name === '') {
            $this->flash('error', 'A family profile needs a name.');
            $this->redirect('/customer/profile/member/' . (int) $id);
            return;
        }

        $updated = (new CustomerFamilyMember())->update($userId, (int) $id, [
            'name'          => $name,
            'relationship'  => $this->text('relationship'),
            'date_of_birth' => $this->text('date_of_birth'),
            'notes'         => $this->text('notes'),
        ]);

        if (!$updated) {
            $this->flash('error', 'That family profile could not be updated.');
            $this->redirect('/customer/profile');
            return;
        }

        $this->audit('Updated family member ' . $updated['name']);
        $this->flash('success', $updated['name'] . '\'s profile was updated.');
        $this->redirect('/customer/profile/member/' . (int) $id);
    }

    /**
     * Remove a family member.
     *
     * Two things block a delete, and both are explained rather than silently
     * ignored: the account holder's own record, and anyone a prescription has
     * already been uploaded for - deleting them would leave a prescription
     * pointing at a patient who no longer exists.
     */
    public function deleteFamilyMember($id): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_CUSTOMER);

        $userId  = (int) ($this->currentUser()['id'] ?? 0);
        $model   = new CustomerFamilyMember();
        $memberId = (int) $id;
        $member  = $model->find($userId, $memberId);

        if (!$member) {
            $this->flash('error', 'That family profile could not be found.');
            $this->redirect('/customer/profile');
            return;
        }

        if (!CustomerFamilyMember::isDeletable($member)) {
            $this->flash('error', 'Your own profile cannot be removed.');
            $this->redirect('/customer/profile/member/' . $memberId);
            return;
        }

        // A member with orders or prescriptions keeps their record, so the
        // history still says who each one was for.
        $history = $model->historyCount($userId, $memberId);
        if ($history['orders'] > 0 || $history['prescriptions'] > 0) {
            $this->flash('error', $member['name'] . ' cannot be removed: they are named on '
                . $history['orders'] . ' order(s) and ' . $history['prescriptions']
                . ' prescription(s), and those records must keep showing who they were for.');
            $this->redirect('/customer/profile/member/' . $memberId);
            return;
        }

        if (!$model->delete($userId, $memberId)) {
            $this->flash('error', 'That family profile could not be removed.');
            $this->redirect('/customer/profile/member/' . $memberId);
            return;
        }

        $this->audit('Removed family member ' . $member['name']);
        $this->flash('success', $member['name'] . ' was removed from your family profiles.');
        $this->redirect('/customer/profile');
    }

    /* ==================================================================
     * Health flags - allergies and conditions, per family member
     * ================================================================== */

    /** Record an allergy or a condition against one member. */
    public function addMemberFlag($id): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_CUSTOMER);

        $userId = (int) ($this->currentUser()['id'] ?? 0);
        $type   = $this->text('type', Status::FLAG_ALLERGY);
        $value  = $this->text('value');

        $this->saveFlag($userId, (int) $id, $type, $value);

        $this->redirect('/customer/profile/member/' . (int) $id);
    }

    /** Remove an allergy or a condition from one member. */
    public function deleteMemberFlag(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_CUSTOMER);

        $userId   = (int) ($this->currentUser()['id'] ?? 0);
        $memberId = (int) $this->input('member_id', 0);

        $removed = (new CustomerFamilyMember())->deleteFlag($userId, $memberId, (int) $this->input('flag_id', 0));

        $this->flash(
            $removed ? 'success' : 'error',
            $removed ? 'Removed from the health profile.' : 'That entry could not be removed.'
        );

        // Back to whichever page the form was on: the profile page for the
        // account holder, the member page for everyone else.
        header('Location: ' . $this->safeReferer('/customer/profile'));
        exit;
    }

    /**
     * Shortcut used by the Health Profile card on the profile page: the
     * account holder's own allergies are simply the 'Self' member's.
     */
    public function addAllergy(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_CUSTOMER);
        $this->addOwnFlag(Status::FLAG_ALLERGY);
    }

    public function addCondition(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_CUSTOMER);
        $this->addOwnFlag(Status::FLAG_CONDITION);
    }

    private function addOwnFlag(string $type): void
    {
        $userId = (int) ($this->currentUser()['id'] ?? 0);
        $self   = (new CustomerFamilyMember())->accountHolder($userId);

        if (!$self) {
            $this->flash('error', 'Add your own profile under Family Profiles first.');
            $this->redirect('/customer/profile');
            return;
        }

        $this->saveFlag($userId, (int) $self['id'], $type, $this->text('value'));
        $this->redirect('/customer/profile');
    }

    /** One place for the add-a-flag result message, used by both entry points. */
    private function saveFlag(int $userId, int $memberId, string $type, string $value): void
    {
        $label = $type === Status::FLAG_CONDITION ? 'condition' : 'allergy';

        if ($value === '') {
            $this->flash('error', 'Enter a ' . $label . ' before adding it.');
            return;
        }

        $flag = (new CustomerFamilyMember())->addFlag($userId, $memberId, $type, $value);

        $this->flash(
            $flag ? 'success' : 'error',
            $flag
                ? $flag['value'] . ' added to the health profile.'
                : 'That ' . $label . ' is already recorded.'
        );
    }

    /* ==================================================================
     * Addresses - CREATE, UPDATE, DELETE
     * ================================================================== */

    public function addAddress(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_CUSTOMER);

        $userId  = (int) ($this->currentUser()['id'] ?? 0);

        $address = (new CustomerAddress())->create($userId, [
            'label'      => $this->text('label', 'Other'),
            'line1'      => $this->text('line1'),
            'city'       => $this->text('city'),
            'postcode'   => $this->text('postcode'),
            'phone'      => $this->text('phone'),
            'is_default' => (bool) $this->input('is_default', false),
        ]);

        if ($address) {
            $this->audit('Added a delivery address');
        }

        $this->flash(
            $address ? 'success' : 'error',
            $address
                ? 'Address saved.'
                : 'Please fill in the street address and the city.'
        );

        $this->redirect('/customer/profile');
    }

    public function updateAddress($id): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_CUSTOMER);

        $userId  = (int) ($this->currentUser()['id'] ?? 0);

        $address = (new CustomerAddress())->update($userId, (int) $id, [
            'label'      => $this->text('label'),
            'line1'      => $this->text('line1'),
            'city'       => $this->text('city'),
            'postcode'   => $this->text('postcode'),
            'phone'      => $this->text('phone'),
            'is_default' => (bool) $this->input('is_default', false),
        ]);

        if ($address) {
            $this->audit('Updated a delivery address');
        }

        $this->flash(
            $address ? 'success' : 'error',
            $address
                ? 'Address updated.'
                : 'That address could not be updated. Check the street address and the city.'
        );

        $this->redirect('/customer/profile');
    }

    public function deleteAddress($id): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_CUSTOMER);

        $userId  = (int) ($this->currentUser()['id'] ?? 0);
        $removed = (new CustomerAddress())->delete($userId, (int) $id);

        if ($removed) {
            $this->audit('Removed a delivery address');
        }

        $this->flash(
            $removed ? 'success' : 'error',
            $removed ? 'Address removed.' : 'That address could not be removed.'
        );

        $this->redirect('/customer/profile');
    }

    public function setDefaultAddress($id): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_CUSTOMER);

        $userId = (int) ($this->currentUser()['id'] ?? 0);
        (new CustomerAddress())->setDefault($userId, (int) $id);

        $this->audit('Changed the default delivery address');
        $this->flash('success', 'Default delivery address changed.');
        $this->redirect('/customer/profile');
    }

    /** One audit_log row for a profile change (module User_management). */
    private function audit(string $description): void
    {
        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_USER_MANAGEMENT, 'Customer: ' . $description);
    }
}
