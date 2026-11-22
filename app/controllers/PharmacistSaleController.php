<?php
/**
 * PharmacistSaleController - counter (physical) sales.
 *
 *   create()            show the sale form
 *   store()             POST: validate, save the sale, then (if ticked) give
 *                       online access, go to the receipt
 *   completed($id)      "sale recorded" screen (+ a temporary password, once)
 *   show($id)           printable bill
 *   edit($id)           edit quantities form
 *   update($id)         POST: save new quantities, go to the bill
 *   cancel($id)         POST: cancel / refund a sale, go to the history
 *   details($id)        comprehensive order details screen
 *
 * No SQL here - everything goes through the PhysicalSale model.
 */
class PharmacistSaleController extends PharmacistBaseController
{
    protected string $viewBase = 'pharmacist';

    /** The only choices the cancel button may send. */
    private const CANCEL_TYPES = [PhysicalSale::LABEL_CANCELLED, PhysicalSale::LABEL_REFUNDED];

    /** The only payment methods the counter accepts. */
    private const PAYMENT_METHODS = [Status::PAY_CASH, Status::PAY_CARD];

    /* What the NIC on the sale form turned out to be (lookupNic()). */
    private const NIC_BLANK      = 'blank';        // no NIC: Walk-in
    private const NIC_INVALID    = 'invalid';      // not a valid NIC (reason shown)
    private const NIC_FOUND      = 'found';        // an Active customer record: link the sale to it
    private const NIC_NOT_FOUND  = 'not_found';    // nobody has it: the pharmacist may create a record
    private const NIC_NOT_USABLE = 'not_usable';   // staff, inactive or the Walk-in row: cannot be linked

    /**
     * Session key that carries a temporary password from store() to the
     * completed page, ONCE (follow-up 6B: "Give online access" at the counter).
     */
    private const ACCESS_SESSION_KEY = 'sale_temp_password';

    /**
     * GET /pharmacist/sales
     *
     * After "Check NIC" or a refused sale, the same screen comes back with
     * everything that was typed ($old): the page's script rebuilds the
     * medicine lines from it, so nothing has to be entered again.
     */
    public function create(): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);

        $old = Session::takeOld();

        $this->render('sale.create', [
            'stock'           => (new PhysicalSale())->getAvailableStock(),
            'old'             => $old,
            'lookup'          => $this->lookupNic((string) ($old['customer_nic'] ?? '')),
            'page_title'      => 'Physical Sale',
            'active_page'     => 'sales',
            'page_css'        => 'physicalSale.css',
            'container_class' => 'dashboard-container',
        ]);
    }

    /**
     * POST /pharmacist/sales/check-nic - the "Check NIC" button (NIC change, D5).
     * It only LOOKS: it keeps the whole form and shows the same screen again
     * with who the NIC belongs to. Nothing is saved here; store() checks it
     * all again when the sale is completed.
     */
    public function checkNic(): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);
        $this->verifyCsrf();

        Session::keepOld($_POST);
        $this->redirect('/pharmacist/sales');
    }

    /** POST /pharmacist/sales */
    public function store(): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);
        $this->verifyCsrf();

        $customerName  = $this->text('customer_name');
        $notes         = $this->text('notes');
        $paymentMethod = $this->text('payment_method', Status::PAY_CASH);

        if (mb_strlen($customerName) > 150 || mb_strlen($notes) > 1000) {
            $this->back('The customer name or notes are too long.');
        }
        if (!in_array($paymentMethod, self::PAYMENT_METHODS, true)) {
            $this->back('Please choose Cash or Card.');
        }

        // Capture dispensed quantity, prescribed quantity, frequency and the
        // prescription tick per medicine. The batches are chosen by FEFO in the model.
        $items = [];
        foreach ((array) ($_POST['items'] ?? []) as $row) {
            $medicineId    = filter_var($row['medicine_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $quantity      = filter_var($row['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]);
            $prescribedQty = filter_var($row['prescribed_quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]);
            $frequency     = trim($row['frequency'] ?? '');

            if ($medicineId === false || $quantity === false) {
                $this->back('Every quantity must be a whole number of 1 or more.');
            }
            // physical_order_items.frequency is VARCHAR(50): reject, never cut.
            if (mb_strlen($frequency) > 50) {
                $this->back('Frequency must be 50 characters or fewer.');
            }
            // One medicine once per sale: two rows would each plan on the same batch units.
            if (isset($items[$medicineId])) {
                $this->back('The same medicine is on the sale twice. Change its quantity instead.');
            }

            $items[$medicineId] = [
                'medicine_id'         => $medicineId,
                'quantity'            => $quantity,
                'prescribed_quantity' => $prescribedQty !== false ? $prescribedQty : null,
                'frequency'           => $frequency !== '' ? $frequency : null,
                'prescription_seen'   => ($row['prescription_seen'] ?? '') === '1',
            ];
        }

        if (!$items) {
            $this->back('Add at least one medicine to the sale.');
        }

        // Prescription details (decision C5). The model knows which medicines
        // are prescription-only and refuses the sale if they are missing; here
        // we only check that what was typed fits and the date is real.
        $rx = [
            'patient_name'      => $this->text('rx_patient_name'),
            'doctor_name'       => $this->text('rx_doctor_name'),
            'prescription_date' => $this->text('rx_date'),
        ];
        if (mb_strlen($rx['patient_name']) > 150 || mb_strlen($rx['doctor_name']) > 150) {
            $this->back('The patient or doctor name is too long (150 characters at most).');
        }
        if ($rx['prescription_date'] !== ''
            && (!$this->isDate($rx['prescription_date']) || $rx['prescription_date'] > date('Y-m-d'))) {
            $this->back('The prescription date must be a real date and not in the future.');
        }

        // Who the sale is for: a customer record, a new record, or the Walk-in row.
        $customer   = $this->saleCustomer();
        $customerId = $customer['id'];

        $model   = new PhysicalSale();
        $orderId = $model->createSale((int) Session::id(), $customerName, $items, $paymentMethod, $notes, $customerId, $rx);

        if ($orderId === null) {
            $this->back($model->error);
        }

        (new AuditLog())->record(Status::ACTION_CREATE, Status::MODULE_ORDER,
            'POS sale #POS-' . $orderId . ' created (' . count($items) . ' item(s), ' . $paymentMethod
            . ', customer record #' . $customerId . ')');

        // "Give online access" (follow-up 6B). Only AFTER the sale succeeded,
        // so a refused sale never issues a password. The tick is ignored
        // unless saleCustomer() decided this record may get access; the model
        // checks every rule again in its WHERE.
        if (($_POST['give_online_access'] ?? '') === '1' && $customer['may_get_access']) {
            $password = (new PharmacistCustomer())->upgrade($customerId, 'counter sale #POS-' . $orderId);

            if ($password === null) {
                $this->flash('error', 'The sale is saved, but online access could not be given. Use the Customers page.');
            } else {
                // Carried to the completed page only, and removed there: shown ONCE.
                $_SESSION[self::ACCESS_SESSION_KEY] = ['order_id' => $orderId, 'password' => $password];
            }
        }

        $this->redirect('/pharmacist/sales/' . $orderId . '/completed');
    }

    /** GET /pharmacist/sales/{id}/completed */
    public function completed($id): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);

        // A sale that does not exist is a 404 (findOrder), never a made-up receipt.
        $order = $this->findOrder($id);

        // A temporary password given with this sale is shown here ONCE: it is
        // removed from the session now, so a reload shows nothing.
        $carried = $_SESSION[self::ACCESS_SESSION_KEY] ?? null;
        unset($_SESSION[self::ACCESS_SESSION_KEY]);

        $tempPassword = (is_array($carried) && (int) $carried['order_id'] === (int) $order['order_id'])
            ? $carried['password'] : null;

        if ($tempPassword !== null) {
            // Do not let the browser keep a copy of the page with the password.
            header('Cache-Control: no-store');
        }

        $this->renderBare('sale.completed', ['order' => $order, 'temp_password' => $tempPassword]);
    }

    /** GET /pharmacist/sales/{id}/bill */
    public function show($id): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);

        $this->renderBare('sale.bill', ['order' => $this->findOrder($id)]);
    }

    /** GET /pharmacist/sales/{id}/edit */
    public function edit($id): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);

        $order = $this->findOrder($id);

        if ($order['status'] !== PhysicalSale::LABEL_COMPLETED) {
            $this->fail('/pharmacist/history', 'A cancelled or refunded sale cannot be edited.');
        }

        $this->renderBare('sale.edit', ['order' => $order]);
    }

    /** POST /pharmacist/sales/{id}/update */
    public function update($id): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);
        $this->verifyCsrf();

        $order = $this->findOrder($id);
        $back  = '/pharmacist/sales/' . $order['order_id'] . '/edit';

        $quantities = [];
        foreach ((array) ($_POST['items'] ?? []) as $itemId => $qty) {
            $itemId = filter_var($itemId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $qty    = filter_var($qty, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]);

            if ($itemId === false || $qty === false) {
                $this->fail($back, 'Every quantity must be a whole number of 1 or more.');
            }
            $quantities[$itemId] = $qty;
        }
        if (!$quantities) {
            $this->fail($back, 'There is nothing to update.');
        }

        $model = new PhysicalSale();

        if (!$model->updateQuantities((int) $order['order_id'], $quantities, (int) Session::id())) {
            $this->fail($back, $model->error);
        }

        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_ORDER,
            'POS sale #POS-' . $order['order_id'] . ' quantities edited');

        $this->flash('success', 'Quantities updated.');
        $this->redirect('/pharmacist/sales/' . $order['order_id'] . '/bill');
    }

    /** POST /pharmacist/sales/{id}/cancel */
    public function cancel($id): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);
        $this->verifyCsrf();

        $order  = $this->findOrder($id);
        $type   = $this->text('action_type');
        $reason = mb_substr($this->text('cancellation_reason', 'Pharmacist Voided'), 0, 200);

        if (!in_array($type, self::CANCEL_TYPES, true)) {
            $this->fail('/pharmacist/history', 'That action is not allowed.');
        }
        if ($reason === '') {
            $reason = 'Pharmacist Voided';
        }

        $model = new PhysicalSale();

        if (!$model->cancelSale((int) $order['order_id'], (int) Session::id(), $type, $reason)) {
            $this->fail('/pharmacist/history', $model->error);
        }

        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_ORDER,
            'POS sale #POS-' . $order['order_id'] . ' ' . strtolower($type) . ': ' . $reason);

        $this->flash('success', 'Sale #POS-' . $order['order_id'] . ' marked as ' . strtolower($type) . '. Stock was restored.');
        $this->redirect('/pharmacist/history');
    }

    /* ------------------------------------------------------------------ */

    /** The sale for a URL id, or a 404 if the id is not a real sale. */
    private function findOrder($id): array
    {
        $orderId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $order   = $orderId === false ? null : (new PhysicalSale())->getOrderDetails($orderId);

        if ($order === null) {
            $this->notFound();
        }

        return $order;
    }

    /** Flash an error message and go back to a page. */
    private function fail(string $path, string $message): void
    {
        $this->flash('error', $message);
        $this->redirect($path);
    }

    /**
     * A refused NEW sale: back to the sale screen with the message AND
     * everything that was typed (the medicine lines, the NIC, the
     * prescription details), so nothing has to be entered again.
     */
    private function back(string $message): void
    {
        Session::keepOld($_POST);
        $this->fail('/pharmacist/sales', $message);
    }

    /**
     * What the NIC typed on the sale form is (D5). Used to show the result
     * on the screen (create) and to decide in store(), so both always agree.
     */
    private function lookupNic(string $typed): array
    {
        if (trim($typed) === '') {
            return ['state' => self::NIC_BLANK];
        }

        $nic = Nic::normalize($typed);
        if ($nic === null) {
            return ['state' => self::NIC_INVALID, 'message' => Nic::error($typed)];
        }

        $row = (new PharmacistCustomer())->findAnyByNic($nic);
        if ($row === null) {
            return ['state' => self::NIC_NOT_FOUND, 'nic' => $nic];
        }
        if (!PharmacistCustomer::canBuyAtCounter($row)) {
            return ['state' => self::NIC_NOT_USABLE, 'nic' => $nic];
        }

        return [
            'state'         => self::NIC_FOUND,
            'nic'           => $nic,
            'user_id'       => (int) $row['user_id'],
            'name'          => $row['full_name'],
            'masked_mobile' => Mobile::mask((string) $row['phone']),
            'has_account'   => (int) $row['has_password'] === 1,   // already has online access
        ];
    }

    /**
     * Who a new sale is for (D5). The NIC is asked for but never forced:
     *   blank      -> the Walk-in row (found by is_walk_in = 1, never a typed id)
     *   found      -> that customer, after the "I have checked" tick
     *   not found  -> a NEW record (name + mobile + tick), audited
     *   invalid / not usable -> back to the screen with the reason; clearing
     *                the NIC always lets the sale go on as Walk-in
     *
     * Returns ['id' => customer_id, 'may_get_access' => bool]. may_get_access
     * (follow-up 6B) is true only for a checked, Active customer record with
     * NO password, or a record created right now: never the Walk-in row and
     * never a record that already has an account.
     */
    private function saleCustomer(): array
    {
        $lookup  = $this->lookupNic($this->text('customer_nic'));
        $checked = ($_POST['nic_checked'] ?? '') === '1';
        $clear   = ' Or clear the NIC to sell as Walk-in.';

        switch ($lookup['state']) {
            case self::NIC_BLANK:
                $walkInId = (new User())->walkInId();
                if ($walkInId === null) {
                    $this->back('The "Walk-in Customer" record is missing. Run database/022_walk_in_customer.sql.');
                }
                return ['id' => $walkInId, 'may_get_access' => false];

            case self::NIC_INVALID:
                $this->back($lookup['message'] . $clear);

            case self::NIC_NOT_USABLE:
                $this->back('This NIC cannot be used for a counter sale.' . $clear);

            case self::NIC_FOUND:
                if (!$checked) {
                    $this->back('Tick "I have checked the customer\'s NIC" to link the sale.' . $clear);
                }
                return ['id' => $lookup['user_id'], 'may_get_access' => !$lookup['has_account']];
        }

        // NIC_NOT_FOUND: make a customer record (no password, cannot log in).
        $name   = $this->text('new_customer_name');
        $mobile = Mobile::normalize($this->text('new_customer_mobile'));

        if (mb_strlen($name) < 3 || mb_strlen($name) > 150) {
            $this->back('No customer has this NIC. Enter their full name (3 to 150 characters) to create a record.' . $clear);
        }
        if ($mobile === null) {
            $this->back('Enter a valid mobile number for the new customer, e.g. 077 123 4567.' . $clear);
        }
        if (!$checked) {
            $this->back('Tick "I have checked the customer\'s NIC" to create the record.' . $clear);
        }

        try {
            $newId = (new PharmacistCustomer())->createRecord($name, $lookup['nic'], $mobile);
        } catch (Throwable $e) {
            // Only the error type and code: a duplicate-key message would contain the NIC.
            error_log('POS create customer record failed: ' . get_class($e) . ' ' . $e->getCode());
            $this->back('The customer record could not be created. Please try again.');
        }

        (new AuditLog())->record(Status::ACTION_CREATE, Status::MODULE_USER_MANAGEMENT,
            'Created customer record #' . $newId . ' at the counter (NIC ' . Nic::mask($lookup['nic']) . ')');

        return ['id' => $newId, 'may_get_access' => true];
    }

    /** GET /pharmacist/sales/{id}/details */
    public function details($id): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);

        $order = $this->findOrder($id);

        $this->render('sale.details', [
            'order'           => $order,
            'page_title'      => 'Order Details #POS-' . $order['order_id'],
            'active_page'     => 'history',
            'page_css'        => 'physicalSale.css',
            'container_class' => 'dashboard-container',
        ]);
    }
}