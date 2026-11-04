<?php
/**
 * AdminAccountController - user accounts.
 *
 *   index()        list (search name / email / phone, role and status filters, 10 per page)
 *   create()       Create Staff Account form
 *   store()        POST: create a staff account (+ its profile row)
 *   detail()       one account (?id=); ?mode=edit shows the edit form
 *   update()       POST: save contact details
 *   deactivate()   POST: status Inactive (soft delete, blocks login)
 *   reactivate()   POST: status Active again
 *
 * Rules:
 *   - Only STAFF accounts are created here (Pharmacist, Inventory_Manager,
 *     Delivery_Partner). Customers register themselves.
 *   - Customers can only be viewed and activated / deactivated.
 *   - Accounts are never deleted. An account's role never changes.
 *   - An Admin cannot deactivate their own account, and the last active
 *     Admin can never be deactivated.
 *   - A Delivery Partner holding active deliveries cannot be deactivated:
 *     they could no longer log in to finish or report them.
 */
class AdminAccountController extends AdminBaseController
{
    /** GET /admin/accounts?q=&role=&status=&page= */
    public function index(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $role   = $this->text('role');
        $status = $this->text('status');
        $filters = [
            'q'      => mb_substr($this->text('q'), 0, 100),
            'role'   => in_array($role, Status::ROLES, true) ? $role : '',
            'status' => in_array($status, Status::USER_STATUSES, true) ? $status : '',
        ];

        $model   = new AdminAccount();
        $perPage = AdminAccount::PER_PAGE;
        $total   = $model->count($filters);
        $pages   = max(1, (int) ceil($total / $perPage));
        $page    = min($pages, max(1, (int) ($_GET['page'] ?? 1)));

        $this->render('accounts/index', [
            'accounts'    => $model->list($filters, $perPage, ($page - 1) * $perPage),
            'summary'     => $model->summary(),
            'filters'     => $filters,
            'roles'       => Status::ROLES,
            'statuses'    => Status::USER_STATUSES,
            'total'       => $total,
            'page'        => $page,
            'pages'       => $pages,
            'per_page'    => $perPage,
            'page_title'  => 'Accounts Management',
            'active_page' => 'accounts',
            'page_css'    => 'accounts.css',
        ]);
    }

    /** GET /admin/accounts/create */
    public function create(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $this->showCreateForm([], []);
    }

    /** POST /admin/accounts/create */
    public function store(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_ADMIN);

        $model = new AdminAccount();
        $data = [
            'full_name' => $this->text('full_name'),
            'email'     => $this->text('email'),
            'phone'     => $this->text('phone'),
            'address'   => $this->text('address'),
            'role'      => $this->text('role'),
        ];
        $profile = [
            'license_number' => $this->text('license_number'),
            'vehicle_type'   => $this->text('vehicle_type'),
            'vehicle_number' => $this->text('vehicle_number'),
        ];
        // Never trim passwords: spaces can be part of them.
        $password = (string) ($_POST['password'] ?? '');
        $confirm  = (string) ($_POST['confirm_password'] ?? '');

        $errors = $this->checkContactDetails($model, $data, 0);

        if (!in_array($data['role'], Status::STAFF_ROLES, true)) {
            $errors['role'] = 'Choose a staff role. Customers register themselves.';
        }
        if (strlen($password) < 8) {
            $errors['password'] = 'The password must be at least 8 characters.';
        } elseif ($password !== $confirm) {
            $errors['confirm_password'] = 'The two passwords do not match.';
        }

        // The profile table of the chosen role needs its own details.
        if ($data['role'] === Status::ROLE_PHARMACIST) {
            if ($profile['license_number'] === '') {
                $errors['license_number'] = 'A pharmacist needs a licence number.';
            } elseif (mb_strlen($profile['license_number']) > AdminAccount::MAX_LENGTHS['license_number']) {
                $errors['license_number'] = 'Must be 50 characters or fewer.';
            } elseif ($model->licenseTaken($profile['license_number'])) {
                $errors['license_number'] = 'Another pharmacist already has this licence number.';
            }
        }
        if ($data['role'] === Status::ROLE_DELIVERY_PARTNER) {
            if (!in_array($profile['vehicle_type'], Status::VEHICLE_TYPES, true)) {
                $errors['vehicle_type'] = 'Choose a vehicle type.';
            }
            if ($profile['vehicle_number'] === '') {
                $errors['vehicle_number'] = 'A delivery partner needs a vehicle number.';
            } elseif (mb_strlen($profile['vehicle_number']) > AdminAccount::MAX_LENGTHS['vehicle_number']) {
                $errors['vehicle_number'] = 'Must be 20 characters or fewer.';
            }
        }

        if ($errors) {
            $this->showCreateForm($_POST, $errors);
            return;
        }

        $data['address'] = $data['address'] !== '' ? $data['address'] : null;

        try {
            $newId = $model->createStaff($data, $password, $profile);
        } catch (Throwable $e) {
            error_log('Create staff account failed: ' . $e->getMessage());
            $this->showCreateForm($_POST, ['form' => 'The account could not be created. Nothing was saved. Please try again.']);
            return;
        }

        (new AuditLog())->record(Status::ACTION_CREATE, Status::MODULE_USER_MANAGEMENT,
            'Created ' . $data['role'] . ' account #' . $newId . ' "' . $data['full_name'] . '"');

        $this->flash('success', 'Account for "' . $data['full_name'] . '" was created. They can log in now.');
        $this->redirect('/admin/accounts/detail?id=' . $newId);
    }

    /** GET /admin/accounts/detail?id=&mode=edit */
    public function detail(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $account = (new AdminAccount())->find((int) $this->text('id'));
        if (!$account) {
            $this->notFound();
        }

        // Customers are view + activate/deactivate only, so no edit form for them.
        $canEdit = $account['role'] !== Status::ROLE_CUSTOMER;
        $this->showDetail($account, $canEdit && $this->text('mode') === 'edit', []);
    }

    /** POST /admin/accounts/update */
    public function update(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_ADMIN);

        $model   = new AdminAccount();
        $account = $model->find((int) $this->text('id'));
        if (!$account) {
            $this->notFound();
        }
        $id = (int) $account['user_id'];

        if ($account['role'] === Status::ROLE_CUSTOMER) {
            $this->flash('error', 'Customer details are managed by the customer. You can only activate or deactivate the account.');
            $this->redirect('/admin/accounts/detail?id=' . $id);
        }

        // The form has no role field. A posted role that differs means someone
        // edited the page by hand - and roles never change, least of all your own.
        $postedRole = $this->text('role');
        if ($postedRole !== '' && $postedRole !== $account['role']) {
            $this->flash('error', $id === (int) Session::id()
                ? 'You cannot change your own role.'
                : 'An account\'s role cannot be changed. Create a new staff account instead.');
            $this->redirect('/admin/accounts/detail?id=' . $id);
        }

        $data = [
            'full_name' => $this->text('full_name'),
            'email'     => $this->text('email'),
            'phone'     => $this->text('phone'),
            'address'   => $this->text('address'),
        ];
        $errors = $this->checkContactDetails($model, $data, $id);

        if ($errors) {
            $this->showDetail(array_merge($account, $data), true, $errors);
            return;
        }

        $model->updateDetails($id, $data['full_name'], $data['email'], $data['phone'],
            $data['address'] !== '' ? $data['address'] : null);

        // Editing your own account: keep the name in the sidebar up to date.
        if ($id === (int) Session::id()) {
            Session::set('name', $data['full_name']);
        }

        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_USER_MANAGEMENT,
            'Updated account #' . $id . ' "' . $data['full_name'] . '" (contact details)');

        $this->flash('success', 'Account details saved.');
        $this->redirect('/admin/accounts/detail?id=' . $id);
    }

    /** POST /admin/accounts/deactivate (id) - soft delete */
    public function deactivate(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_ADMIN);

        $model   = new AdminAccount();
        $account = $model->find((int) $this->text('id'));
        if (!$account) {
            $this->notFound();
        }
        $id = (int) $account['user_id'];

        // Only a Delivery Partner holds deliveries; every other role stays at 0.
        $activeDeliveries = 0;
        if ($account['role'] === Status::ROLE_DELIVERY_PARTNER) {
            $activeDeliveries = (new AdminDelivery())->countActiveForPartner($id);
        }

        if ($id === (int) Session::id()) {
            $this->flash('error', 'You cannot deactivate your own account.');
        } elseif ($account['role'] === Status::ROLE_ADMIN
                  && $account['status'] === Status::USER_ACTIVE
                  && $model->countActiveAdmins() <= 1) {
            $this->flash('error', 'This is the last active Admin account, so it cannot be deactivated.');
        } elseif ($account['status'] === Status::USER_INACTIVE) {
            $this->flash('error', 'This account is already inactive.');
        } elseif ($activeDeliveries > 0) {
            $this->flash('error', 'This partner has ' . $activeDeliveries
                . ' active deliveries. Re-assign or complete them before deactivating the account.');
        } else {
            $model->setStatus($id, Status::USER_INACTIVE);
            (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_USER_MANAGEMENT,
                'Deactivated account #' . $id . ' "' . $account['full_name'] . '" (' . $account['role'] . ')');
            $this->flash('success', 'Account "' . $account['full_name'] . '" was deactivated. They can no longer log in.');
        }

        header('Location: ' . $this->safeReferer('/admin/accounts/detail?id=' . $id));
        exit;
    }

    /** POST /admin/accounts/reactivate (id) */
    public function reactivate(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_ADMIN);

        $model   = new AdminAccount();
        $account = $model->find((int) $this->text('id'));
        if (!$account) {
            $this->notFound();
        }
        $id = (int) $account['user_id'];

        if ($account['status'] === Status::USER_ACTIVE) {
            $this->flash('error', 'This account is already active.');
        } else {
            $model->setStatus($id, Status::USER_ACTIVE);
            (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_USER_MANAGEMENT,
                'Reactivated account #' . $id . ' "' . $account['full_name'] . '" (' . $account['role'] . ')');
            $this->flash('success', 'Account "' . $account['full_name'] . '" is active again and can log in.');
        }

        header('Location: ' . $this->safeReferer('/admin/accounts/detail?id=' . $id));
        exit;
    }

    /* ------------------------------------------------------------------
     * Private helpers
     * ------------------------------------------------------------------ */

    /**
     * Checks shared by create and edit: name, email (valid + unique), phone,
     * address, all against the users column sizes. $userId = the account
     * being edited (0 when creating), so its own email is not a duplicate.
     */
    private function checkContactDetails(AdminAccount $model, array $data, int $userId): array
    {
        $errors = [];

        if ($data['full_name'] === '') {
            $errors['full_name'] = 'Full name is required.';
        }
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address.';
        } elseif ($model->emailTaken($data['email'], $userId)) {
            $errors['email'] = 'Another account already uses this email address.';
        }
        if (!preg_match('/^\+?[0-9 ()-]{7,20}$/', $data['phone'])) {
            $errors['phone'] = 'Enter a phone number using digits, spaces, + or -.';
        }
        // Lengths must fit the users columns (strict SQL mode rejects longer values).
        foreach (['full_name', 'email', 'phone', 'address'] as $field) {
            $max = AdminAccount::MAX_LENGTHS[$field];
            if (!isset($errors[$field]) && mb_strlen($data[$field]) > $max) {
                $errors[$field] = 'Must be ' . $max . ' characters or fewer.';
            }
        }

        return $errors;
    }

    private function showCreateForm(array $old, array $errors): void
    {
        unset($old['password'], $old['confirm_password']);   // never send passwords back to the page

        $this->render('accounts/create', [
            'old'           => $old,
            'errors'        => $errors,
            'staff_roles'   => Status::STAFF_ROLES,
            'vehicle_types' => Status::VEHICLE_TYPES,
            'page_title'    => 'Create Staff Account',
            'active_page'   => 'accounts',
            'page_css'      => 'accounts.css',
        ]);
    }

    private function showDetail(array $account, bool $editing, array $errors): void
    {
        $this->render('accounts/detail', [
            'account'     => $account,
            'editing'     => $editing,
            'errors'      => $errors,
            'is_self'     => (int) $account['user_id'] === (int) Session::id(),
            // Only a Delivery Partner holds deliveries, so only they get a count.
            'active_deliveries' => $account['role'] === Status::ROLE_DELIVERY_PARTNER
                ? (new AdminDelivery())->countActiveForPartner((int) $account['user_id'])
                : 0,
            'page_title'  => 'Account Details',
            'active_page' => 'accounts',
            'page_css'    => 'accounts.css',
        ]);
    }
}
