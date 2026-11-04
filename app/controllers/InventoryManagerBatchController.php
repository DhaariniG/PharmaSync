<?php
/**
 * InventoryManagerBatchController - Stock & Batches.
 *
 *   index()                  list batches (filters, 10 per page)
 *   create()                 show the Add Batch form
 *   store()                  POST: validate, save batch + stock log, redirect
 *   adjust($id)              show the stock correction form for one batch
 *   saveAdjustment($id)      POST: validate, save the correction + stock log
 *
 * Batches are never deleted or edited in place: a wrong count is fixed
 * with a correction, which writes a stock_changes row with a reason.
 * No SQL here - everything goes through the models.
 */
class InventoryManagerBatchController extends InventoryManagerBaseController
{
    /** DECIMAL(10,2) holds up to 99,999,999.99. */
    private const MAX_PRICE = 99999999.99;

    /** A sensible upper limit for one batch or one correction. */
    private const MAX_QUANTITY = 1000000;

    /** The kinds of correction the form offers (stock_changes.change_type). */
    private const ADJUST_TYPES = [
        Status::CHANGE_ADJUSTMENT => 'Count correction',
        Status::CHANGE_EXPIRED    => 'Expired or unsellable stock written off',
    ];

    /** GET /InventoryManager/batches?medicine_id=&status=&expiring_days=&page= */
    public function index(): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $batches = new InventoryBatch();
        $batches->refreshStatuses();

        $status = $this->text('status');
        $days   = (int) $this->text('expiring_days');
        $filters = [
            'medicine_id'   => (int) $this->text('medicine_id') ?: '',
            'status'        => in_array($status, Status::BATCH_STATUSES, true) ? $status : '',
            'expiring_days' => $days > 0 && $days <= 3650 ? $days : '',
        ];

        $perPage = InventoryBatch::PER_PAGE;
        $total   = $batches->count($filters);
        $pages   = max(1, (int) ceil($total / $perPage));
        $page    = min($pages, max(1, (int) ($_GET['page'] ?? 1)));

        $this->render('batch/index', [
            'batches'     => $batches->list($filters, $perPage, ($page - 1) * $perPage),
            'summary'     => $batches->summary(),
            'filters'     => $filters,
            'medicines'   => (new InventoryMedicine())->options(),
            'statuses'    => Status::BATCH_STATUSES,
            'total'       => $total,
            'page'        => $page,
            'pages'       => $pages,
            'per_page'    => $perPage,
            'page_title'  => 'Stock & Batches',
            'active_page' => 'batches',
            'page_css'    => 'batches_list.css',
        ]);
    }

    /** GET /InventoryManager/batches/create */
    public function create(): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        (new InventoryBatch())->refreshStatuses();

        // ?medicine_id= pre-selects a medicine (e.g. from a low-stock row).
        $this->showCreateForm(['medicine_id' => (int) $this->text('medicine_id') ?: ''], []);
    }

    /** POST /InventoryManager/batches */
    public function store(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        [$data, $notes, $errors] = $this->readBatchForm();

        if ($errors) {
            $this->showCreateForm($_POST, $errors);
            return;
        }

        try {
            $batchId = (new InventoryBatch())->create($data, (int) Session::id(), $notes);
        } catch (Throwable $e) {
            // The transaction was rolled back, so nothing half-saved remains.
            error_log('Add batch failed: ' . $e->getMessage());
            $this->showCreateForm($_POST, ['form' => 'The batch could not be saved. Please try again.']);
            return;
        }

        $medicine = (new InventoryMedicine())->find($data['medicine_id']);
        (new AuditLog())->record(Status::ACTION_CREATE, Status::MODULE_INVENTORY,
            'Added batch #' . $batchId . ' ' . $data['batch_number'] . ' of "' . $medicine['name']
            . '" (+' . $data['quantity'] . ' units)');

        $this->flash('success', 'Batch ' . $data['batch_number'] . ' of ' . $medicine['name']
            . ' added: ' . $data['quantity'] . ' units in stock.');
        $this->redirect('/InventoryManager/batches');
    }

    /** GET /InventoryManager/batches/{id}/adjust?type= */
    public function adjust(string $id): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $model = new InventoryBatch();
        $model->refreshStatuses();

        $batch = $model->find((int) $id);
        if (!$batch) {
            $this->notFound();
        }

        // "Dispose" and "Write off" on Expiry Alerts open this form ready to
        // remove all units. The reason must be true: a batch inside the minimum
        // shelf life has not expired yet.
        $old = [];
        if ($this->text('type') === Status::CHANGE_EXPIRED) {
            $old = [
                'change_type' => Status::CHANGE_EXPIRED,
                'direction'   => 'remove',
                'amount'      => (int) $batch['quantity'],
                'reason'      => $batch['expiry_date'] < date('Y-m-d')
                    ? 'Expired on ' . $batch['expiry_date'] . ', disposed'
                    : 'Too close to expiry to sell (expires ' . $batch['expiry_date'] . '), written off',
            ];
        }

        $this->showAdjustForm($batch, $old, []);
    }

    /** POST /InventoryManager/batches/{id}/adjust */
    public function saveAdjustment(string $id): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $model = new InventoryBatch();
        $batch = $model->find((int) $id);
        if (!$batch) {
            $this->notFound();
        }

        $type      = $this->text('change_type');
        $direction = $this->text('direction');
        $amount    = $this->text('amount');
        $reason    = $this->text('reason');
        $errors    = [];

        if (!isset(self::ADJUST_TYPES[$type])) {
            $errors['change_type'] = 'Choose the kind of correction.';
        }
        if (!in_array($direction, ['add', 'remove'], true)) {
            $errors['direction'] = 'Choose whether units are added or removed.';
        }
        if (!preg_match('/^\d+$/', $amount) || (int) $amount < 1 || (int) $amount > self::MAX_QUANTITY) {
            $errors['amount'] = 'Enter a whole number of units, at least 1.';
        }
        if ($reason === '') {
            $errors['reason'] = 'A reason is required. It is saved in the stock log.';
        } elseif (mb_strlen($reason) > 500) {
            $errors['reason'] = 'Keep the reason under 500 characters.';
        }
        // Throwing expired stock away can only remove units.
        if ($type === Status::CHANGE_EXPIRED && $direction === 'add') {
            $errors['direction'] = 'Writing off stock can only remove units.';
        }

        if ($errors) {
            $this->showAdjustForm($batch, $_POST, $errors);
            return;
        }

        $change = $direction === 'add' ? (int) $amount : -(int) $amount;

        try {
            $newQuantity = $model->adjust((int) $batch['batch_id'], $change, $type, $reason, (int) Session::id());
        } catch (RuntimeException $e) {
            // A message meant for the user, e.g. "only has 12 units".
            $this->showAdjustForm($batch, $_POST, ['amount' => $e->getMessage()]);
            return;
        } catch (Throwable $e) {
            error_log('Batch correction failed: ' . $e->getMessage());
            $this->showAdjustForm($batch, $_POST, ['form' => 'The correction could not be saved. Please try again.']);
            return;
        }

        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_INVENTORY,
            'Stock correction on batch #' . $batch['batch_id'] . ' ' . $batch['batch_number']
            . ' of "' . $batch['medicine_name'] . '": ' . ($change > 0 ? '+' : '') . $change
            . ' (' . $type . '). Reason: ' . $reason);

        $this->flash('success', 'Batch ' . $batch['batch_number'] . ' corrected: '
            . ($change > 0 ? '+' : '') . $change . ' units, now ' . $newQuantity . '.');
        $this->redirect('/InventoryManager/batches');
    }

    /* ------------------------------------------------------------------
     * Private helpers
     * ------------------------------------------------------------------ */

    private function showCreateForm(array $old, array $errors): void
    {
        $this->render('batch/create', [
            'old'         => $old,
            'errors'      => $errors,
            'medicines'   => (new InventoryMedicine())->activeOptions(),
            'suppliers'   => (new InventorySupplier())->activeOptions(),
            'page_title'  => 'Stock & Batches',
            'active_page' => 'batches',
            'page_css'    => 'batches_add.css',
        ]);
    }

    private function showAdjustForm(array $batch, array $old, array $errors): void
    {
        $this->render('batch/adjust', [
            'batch'        => $batch,
            'old'          => $old,
            'errors'       => $errors,
            'adjust_types' => self::ADJUST_TYPES,
            'page_title'   => 'Stock & Batches',
            'active_page'  => 'batches',
            'page_css'     => 'batches_add.css',
        ]);
    }

    /**
     * Read and check the Add Batch form.
     * Returns [$data for the model, $notes, $errors keyed by field].
     */
    private function readBatchForm(): array
    {
        $errors = [];

        $medicineId  = (int) $this->text('medicine_id');
        $supplierId  = (int) $this->text('supplier_id');
        $batchNumber = $this->text('batch_number');
        $quantity    = $this->text('quantity');
        $mfgDate     = $this->text('manufacture_date');
        $expiryDate  = $this->text('expiry_date');
        $notes       = $this->text('notes');

        $medicine = $medicineId ? (new InventoryMedicine())->find($medicineId) : null;
        if (!$medicine || $medicine['status'] !== Status::MEDICINE_ACTIVE) {
            $errors['medicine_id'] = 'Choose an active medicine.';
        }

        if (!$supplierId || !(new InventorySupplier())->isActive($supplierId)) {
            $errors['supplier_id'] = 'Choose an active supplier.';
        }

        if ($batchNumber === '') {
            $errors['batch_number'] = 'Batch number is required.';
        } elseif (mb_strlen($batchNumber) > 50) {
            $errors['batch_number'] = 'Batch number must be 50 characters or fewer.';
        } elseif ($medicine && (new InventoryBatch())->batchNumberExists($medicineId, $batchNumber)) {
            $errors['batch_number'] = 'This medicine already has a batch with this number.';
        }

        if (!preg_match('/^\d+$/', $quantity) || (int) $quantity < 1) {
            $errors['quantity'] = 'Quantity must be a whole number greater than 0.';
        } elseif ((int) $quantity > self::MAX_QUANTITY) {
            $errors['quantity'] = 'Quantity cannot be more than ' . number_format(self::MAX_QUANTITY) . '.';
        }

        $priceError = $this->priceError($this->text('purchase_price'));
        if ($priceError) {
            $errors['purchase_price'] = $priceError;
        }
        $priceError = $this->priceError($this->text('selling_price'));
        if ($priceError) {
            $errors['selling_price'] = $priceError;
        }

        $today = date('Y-m-d');
        if (!$this->isDate($mfgDate)) {
            $errors['manufacture_date'] = 'Enter the manufacturing date.';
        } elseif ($mfgDate > $today) {
            $errors['manufacture_date'] = 'The manufacturing date cannot be in the future.';
        }

        if (!$this->isDate($expiryDate)) {
            $errors['expiry_date'] = 'Enter the expiry date.';
        } elseif ($expiryDate <= $today) {
            $errors['expiry_date'] = 'The expiry date must be in the future.';
        } elseif ($this->isDate($mfgDate) && $expiryDate <= $mfgDate) {
            $errors['expiry_date'] = 'The expiry date must be after the manufacturing date.';
        }

        if (mb_strlen($notes) > 500) {
            $errors['notes'] = 'Keep the notes under 500 characters.';
        }

        $data = [
            'medicine_id'      => $medicineId,
            'supplier_id'      => $supplierId,
            'batch_number'     => $batchNumber,
            'quantity'         => (int) $quantity,
            'manufacture_date' => $mfgDate,
            'expiry_date'      => $expiryDate,
            'purchase_price'   => (float) $this->text('purchase_price'),
            'selling_price'    => (float) $this->text('selling_price'),
        ];

        return [$data, $notes, $errors];
    }

    /** A message if $value is not a valid price (0 or more, 2 decimals), else null. */
    private function priceError(string $value): ?string
    {
        if ($value === '') {
            return 'Price is required.';
        }
        if (!preg_match('/^\d+(\.\d{1,2})?$/', $value)) {
            return 'Enter the price as a number with at most 2 decimals, e.g. 12.50.';
        }
        if ((float) $value > self::MAX_PRICE) {
            return 'Price is too large.';
        }
        return null;
    }
}
