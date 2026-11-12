<?php
/**
 * PharmacistCustomerController - the Pharmacist "Customers" page (NIC change, D6a).
 *
 *   index()          GET  /pharmacist/customers?q=          search (name, NIC, mobile) + "add a record" form
 *   store()          POST /pharmacist/customers             create a record (no password, cannot log in)
 *   show($id)        GET  /pharmacist/customers/{id}        one record: edit form + "give online access"
 *   update($id)      POST /pharmacist/customers/{id}/update  change name and mobile (record WITHOUT a password only)
 *   upgrade($id)     POST /pharmacist/customers/{id}/upgrade give online access: a temporary password
 *   upgraded($id)    GET  /pharmacist/customers/{id}/upgraded shows that temporary password ONCE
 *
 * Only Customer records: staff accounts and the Walk-in row never appear, and
 * every URL with their id is a 404 (PharmacistCustomer::find returns null).
 *
 * Rules:
 *   - The pharmacist must tick that they checked the customer's NIC (create)
 *     or the PHYSICAL NIC card (upgrade): the NIC cannot be verified online.
 *   - A customer who already has an online account keeps their own details
 *     (their profile page), so the pharmacist cannot edit or upgrade them.
 *   - The temporary password is random (random_int), shown once, never
 *     stored in plain text, never in the audit log, and must be changed at
 *     the first login (must_change_password = 1).
 * No SQL here: PharmacistCustomer (model).
 */
class PharmacistCustomerController extends PharmacistBaseController
{
    /** Length of the temporary password (at least 10, as agreed). */
    private const TEMP_PASSWORD_LENGTH = 12;

    /**
     * Letters and digits that cannot be mixed up when read aloud or typed
     * from a slip of paper (no 0/O, 1/l/I).
     */
    private const TEMP_PASSWORD_CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';

    /** Session key that carries the temporary password to the next page, once. */
    private const SESSION_KEY = 'customer_temp_password';

    /** GET /pharmacist/customers?q= */
    public function index(): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);

        $q = mb_substr($this->text('q'), 0, 100);

        $this->render('customers.index', [
            'customers'   => (new PharmacistCustomer())->search($q),
            'q'           => $q,
            'limit'       => PharmacistCustomer::SEARCH_LIMIT,
            'old'         => Session::takeOld(),
            'page_title'  => 'Customers',
            'active_page' => 'customers',
            'page_css'    => 'orderList.css',
        ]);
    }

    /** POST /pharmacist/customers - create a customer record */
    public function store(): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);
        $this->verifyCsrf();

        $model  = new PharmacistCustomer();
        $name   = $this->text('full_name');
        $typed  = $this->text('nic');
        $nic    = Nic::normalize($typed);
        $mobile = Mobile::normalize($this->text('phone'));

        $error = null;
        if (mb_strlen($name) < 3 || mb_strlen($name) > 150) {
            $error = 'Enter the customer\'s full name (3 to 150 characters).';
        } elseif ($nic === null) {
            $error = Nic::error($typed);
        } elseif ($model->nicTaken($nic)) {
            $error = 'This NIC is already registered. Search for it instead.';
        } elseif ($mobile === null) {
            $error = 'Enter a valid mobile number, e.g. 077 123 4567.';
        } elseif (($_POST['nic_checked'] ?? '') !== '1') {
            $error = 'Tick "I have checked the customer\'s NIC" first.';
        }

        if ($error !== null) {
            Session::keepOld($_POST);
            $this->flash('error', $error);
            $this->redirect('/pharmacist/customers');
        }

        try {
            $id = $model->createRecord($name, $nic, $mobile);
        } catch (Throwable $e) {
            // Only the error type and code: a duplicate-key message would contain the NIC.
            error_log('Create customer record failed: ' . get_class($e) . ' ' . $e->getCode());
            Session::keepOld($_POST);
            $this->flash('error', 'The record could not be created. Please try again.');
            $this->redirect('/pharmacist/customers');
        }

        (new AuditLog())->record(Status::ACTION_CREATE, Status::MODULE_USER_MANAGEMENT,
            'Created customer record #' . $id . ' (NIC ' . Nic::mask($nic) . ')');

        $this->flash('success', 'Customer record created.');
        $this->redirect('/pharmacist/customers/' . $id);
    }

    /** GET /pharmacist/customers/{id} */
    public function show($id): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);

        $this->render('customers.show', [
            'customer'    => $this->findCustomer($id),
            'page_title'  => 'Customer',
            'active_page' => 'customers',
            'page_css'    => 'orderList.css',
        ]);
    }

    /** POST /pharmacist/customers/{id}/update - name and mobile, record WITHOUT a password only */
    public function update($id): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);
        $this->verifyCsrf();

        $customer = $this->findCustomer($id);
        $back     = '/pharmacist/customers/' . (int) $customer['user_id'];

        if ((int) $customer['has_password'] === 1) {
            $this->flash('error', 'This customer has an online account: they change their own details on their profile.');
            $this->redirect($back);
        }

        $name   = $this->text('full_name');
        $mobile = Mobile::normalize($this->text('phone'));

        if (mb_strlen($name) < 3 || mb_strlen($name) > 150) {
            $this->flash('error', 'Enter the customer\'s full name (3 to 150 characters).');
            $this->redirect($back);
        }
        if ($mobile === null) {
            $this->flash('error', 'Enter a valid mobile number, e.g. 077 123 4567.');
            $this->redirect($back);
        }

        if (!(new PharmacistCustomer())->updateRecord((int) $customer['user_id'], $name, $mobile)) {
            $this->flash('error', 'Nothing was changed (the record may have just been given online access).');
            $this->redirect($back);
        }

        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_USER_MANAGEMENT,
            'Updated customer record #' . (int) $customer['user_id'] . ' (name, mobile)');

        $this->flash('success', 'Customer record saved.');
        $this->redirect($back);
    }

    /** POST /pharmacist/customers/{id}/upgrade - give online access (D6a) */
    public function upgrade($id): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);
        $this->verifyCsrf();

        $customer = $this->findCustomer($id);
        $userId   = (int) $customer['user_id'];
        $back     = '/pharmacist/customers/' . $userId;

        if ((int) $customer['has_password'] === 1) {
            $this->flash('error', 'This customer already has an online account. They can use "Forgot password" if needed.');
            $this->redirect($back);
        }
        if ($customer['status'] !== Status::USER_ACTIVE) {
            $this->flash('error', 'This record is not active, so it cannot be given online access.');
            $this->redirect($back);
        }
        if (($_POST['physical_nic_checked'] ?? '') !== '1') {
            $this->flash('error', 'Tick "I have checked the physical NIC" first.');
            $this->redirect($back);
        }

        $password = $this->temporaryPassword();

        // The model's WHERE repeats every rule, so this can never overwrite a password.
        if (!(new PharmacistCustomer())->upgrade($userId, $password)) {
            $this->flash('error', 'Online access could not be given. Please reload the page and try again.');
            $this->redirect($back);
        }

        // Never the password itself: only what happened.
        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_USER_MANAGEMENT,
            'Gave online access to customer record #' . $userId . ' (temporary password, must change at first login)');

        // Carried to the next page only, and removed there: shown ONCE.
        $_SESSION[self::SESSION_KEY] = ['user_id' => $userId, 'password' => $password];
        $this->redirect('/pharmacist/customers/' . $userId . '/upgraded');
    }

    /** GET /pharmacist/customers/{id}/upgraded - the temporary password, ONCE */
    public function upgraded($id): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);

        $customer = $this->findCustomer($id);
        $carried  = $_SESSION[self::SESSION_KEY] ?? null;
        unset($_SESSION[self::SESSION_KEY]);

        // Only for the record that was just upgraded; a reload shows nothing.
        $password = (is_array($carried) && (int) $carried['user_id'] === (int) $customer['user_id'])
            ? $carried['password'] : null;

        $this->render('customers.upgraded', [
            'customer'    => $customer,
            'password'    => $password,
            'page_title'  => 'Online Access',
            'active_page' => 'customers',
            'page_css'    => 'orderList.css',
        ]);
    }

    /* ------------------------------------------------------------------ */

    /** The customer record for a URL id, or a 404 (staff, the Walk-in row, a wrong id). */
    private function findCustomer($id): array
    {
        $userId   = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $customer = $userId === false ? null : (new PharmacistCustomer())->find($userId);

        if ($customer === null) {
            $this->notFound();
        }
        return $customer;
    }

    /** A random temporary password: random_int() picks each character (secure randomness). */
    private function temporaryPassword(): string
    {
        $chars    = self::TEMP_PASSWORD_CHARS;
        $password = '';
        for ($i = 0; $i < self::TEMP_PASSWORD_LENGTH; $i++) {
            $password .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $password;
    }
}
