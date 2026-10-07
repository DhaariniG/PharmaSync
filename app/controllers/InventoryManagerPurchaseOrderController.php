<?php
/**
 * InventoryManagerPurchaseOrderController - raising, cancelling and
 * receiving purchase orders.
 *
 *   index()            list (status / supplier filter, counts per status, 10 per page)
 *   create()           Raise PO form (?medicine_id= pre-fills the first row)
 *   store()            POST: validate, save header + items in one transaction
 *   cancel($id)        POST: Pending -> Cancelled
 *   receiveForm($id)   form asking for batch details per item (Approved only)
 *   receive($id)       POST: add the batches, log the stock, PO -> Received
 *
 * Approving and rejecting is the Admin's job (Admin module). Here the
 * approval result is only shown.
 */
class InventoryManagerPurchaseOrderController extends InventoryManagerBaseController
{
    /** DECIMAL(10,2) holds up to 99,999,999.99. */
    private const MAX_PRICE = 99999999.99;

    /** A sensible upper limit for one line. */
    private const MAX_QUANTITY = 1000000;

    /** GET /InventoryManager/purchase-orders?status=&supplier_id=&page= */
    public function index(): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $status = $this->text('status');
        $filters = [
            'status'      => in_array($status, Status::PO_STATUSES, true) ? $status : '',
            'supplier_id' => (int) $this->text('supplier_id') ?: '',
        ];

        $model   = new InventoryPurchaseOrder();
        $perPage = InventoryPurchaseOrder::PER_PAGE;
        $total   = $model->count($filters);
        $pages   = max(1, (int) ceil($total / $perPage));
        $page    = min($pages, max(1, (int) ($_GET['page'] ?? 1)));

        $this->render('purchase_order/index', [
            'orders'      => $model->list($filters, $perPage, ($page - 1) * $perPage),
            'counts'      => $model->countsByStatus(),
            'supplier'    => $filters['supplier_id'] ? (new InventorySupplier())->find($filters['supplier_id']) : null,
            'filters'     => $filters,
            'statuses'    => Status::PO_STATUSES,
            'total'       => $total,
            'page'        => $page,
            'pages'       => $pages,
            'per_page'    => $perPage,
            'page_title'  => 'Purchase Orders',
            'active_page' => 'purchase_orders',
            'page_css'    => 'purchase_orders_list.css',
        ]);
    }

    /** GET /InventoryManager/purchase-orders/create?medicine_id= */
    public function create(): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        // One empty item row, or one row for the medicine sent from an alert page.
        $medicineId = (int) $this->text('medicine_id');
        $this->showCreateForm(['supplier_id' => ''], [['medicine_id' => $medicineId ?: '', 'quantity' => '', 'unit_price' => '']], []);
    }

    /** POST /InventoryManager/purchase-orders */
    public function store(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $supplierId = (int) $this->text('supplier_id');
        $rows       = $this->postedRows();
        $errors     = [];

        if (!$supplierId || !(new InventorySupplier())->isActive($supplierId)) {
            $errors['supplier_id'] = 'Choose an active supplier.';
        }

        [$items, $itemErrors] = $this->checkRows($rows);
        if ($itemErrors) {
            $errors['items'] = $itemErrors;
        }

        if ($errors) {
            $this->showCreateForm(['supplier_id' => $supplierId ?: ''], $rows ?: [['medicine_id' => '', 'quantity' => '', 'unit_price' => '']], $errors);
            return;
        }

        try {
            $purchaseId = (new InventoryPurchaseOrder())->create($supplierId, $items, (int) Session::id());
        } catch (Throwable $e) {
            error_log('Raise PO failed: ' . $e->getMessage());
            $this->showCreateForm(['supplier_id' => $supplierId], $rows, ['form' => 'The purchase order could not be saved. Please try again.']);
            return;
        }

        $number = InventoryPurchaseOrder::number($purchaseId);
        (new AuditLog())->record(Status::ACTION_CREATE, Status::MODULE_INVENTORY,
            'Raised purchase order ' . $number . ' (' . count($items) . ' item(s)) for Admin approval');

        $this->flash('success', 'Purchase order ' . $number . ' was raised and is waiting for Admin approval.');
        $this->redirect('/InventoryManager/purchase-orders');
    }

    /** POST /InventoryManager/purchase-orders/{id}/cancel */
    public function cancel(string $id): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $model = new InventoryPurchaseOrder();
        $order = $model->find((int) $id);
        if (!$order) {
            $this->notFound();
        }

        $number = InventoryPurchaseOrder::number((int) $order['purchase_id']);

        if ($model->cancel((int) $order['purchase_id'])) {
            (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_INVENTORY,
                'Cancelled purchase order ' . $number);
            $this->flash('success', 'Purchase order ' . $number . ' was cancelled.');
        } else {
            $this->flash('error', 'Only a Pending purchase order can be cancelled. ' . $number . ' is ' . $order['status'] . '.');
        }

        header('Location: ' . $this->safeReferer('/InventoryManager/purchase-orders'));
        exit;
    }

    /** GET /InventoryManager/purchase-orders/{id}/receive */
    public function receiveForm(string $id): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $order = $this->approvedOrderOrBack((int) $id);

        // Defaults: quantity = ordered, selling price = the medicine's list price.
        $lines = [];
        foreach ($order['items'] as $item) {
            $lines[$item['item_id']] = [
                'batch_number'     => '',
                'manufacture_date' => '',
                'expiry_date'      => '',
                'quantity'         => $item['quantity_ordered'],
                'selling_price'    => $item['list_price'],
            ];
        }

        $this->showReceiveForm($order, $lines, []);
    }

    /** POST /InventoryManager/purchase-orders/{id}/receive */
    public function receive(string $id): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $order  = $this->approvedOrderOrBack((int) $id);
        $posted = (array) ($_POST['lines'] ?? []);
        [$lines, $errors] = $this->checkReceiveLines($order['items'], $posted);

        if ($errors) {
            $this->showReceiveForm($order, $posted, $errors);
            return;
        }

        $number = InventoryPurchaseOrder::number((int) $order['purchase_id']);

        try {
            (new InventoryPurchaseOrder())->receive((int) $order['purchase_id'], $lines, (int) Session::id());
        } catch (RuntimeException $e) {
            $this->flash('error', $e->getMessage());
            $this->redirect('/InventoryManager/purchase-orders');
        } catch (Throwable $e) {
            error_log('Receive PO failed: ' . $e->getMessage());
            $this->showReceiveForm($order, $posted, ['form' => 'The stock could not be received. Nothing was saved. Please try again.']);
            return;
        }

        (new InventoryBatch())->refreshStatuses();

        $units = array_sum(array_column($lines, 'quantity'));
        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_INVENTORY,
            'Received purchase order ' . $number . ': ' . count($lines) . ' batch(es), ' . $units . ' units added');

        $this->flash('success', 'Purchase order ' . $number . ' received: ' . count($lines) . ' new batch(es), ' . $units . ' units added to stock.');
        $this->redirect('/InventoryManager/purchase-orders');
    }

    /* ------------------------------------------------------------------
     * Private helpers
     * ------------------------------------------------------------------ */

    private function showCreateForm(array $old, array $rows, array $errors): void
    {
        $this->render('purchase_order/create', [
            'old'         => $old,
            'rows'        => $rows,
            'errors'      => $errors,
            'suppliers'   => (new InventorySupplier())->activeOptions(),
            'medicines'   => (new InventoryMedicine())->activeOptions(),
            'page_title'  => 'Purchase Orders',
            'active_page' => 'purchase_orders',
            'page_css'    => 'purchase_orders_add.css',
        ]);
    }

    private function showReceiveForm(array $order, array $lines, array $errors): void
    {
        $this->render('purchase_order/receive', [
            'order'       => $order,
            'number'      => InventoryPurchaseOrder::number((int) $order['purchase_id']),
            'lines'       => $lines,
            'errors'      => $errors,
            'page_title'  => 'Purchase Orders',
            'active_page' => 'purchase_orders',
            'page_css'    => 'purchase_orders_receive.css',
        ]);
    }

    /** The order if it exists and is Approved; otherwise go back with a message. */
    private function approvedOrderOrBack(int $id): array
    {
        $order = (new InventoryPurchaseOrder())->find($id);
        if (!$order) {
            $this->notFound();
        }
        if ($order['status'] !== Status::PO_APPROVED) {
            $this->flash('error', 'Only an Approved purchase order can be received. '
                . InventoryPurchaseOrder::number($id) . ' is ' . $order['status'] . '.');
            $this->redirect('/InventoryManager/purchase-orders');
        }
        return $order;
    }

    /**
     * The item rows from the form. The form sends three parallel lists:
     * medicine_id[], quantity[], unit_price[] (row 0 is the first of each).
     * Completely empty rows are dropped.
     */
    private function postedRows(): array
    {
        $medicineIds = (array) ($_POST['medicine_id'] ?? []);
        $quantities  = (array) ($_POST['quantity'] ?? []);
        $prices      = (array) ($_POST['unit_price'] ?? []);

        $rows = [];
        foreach ($medicineIds as $i => $medicineId) {
            $row = [
                'medicine_id' => trim((string) $medicineId),
                'quantity'    => trim((string) ($quantities[$i] ?? '')),
                'unit_price'  => trim((string) ($prices[$i] ?? '')),
            ];
            if ($row['medicine_id'] !== '' || $row['quantity'] !== '' || $row['unit_price'] !== '') {
                $rows[] = $row;
            }
        }
        return $rows;
    }

    /**
     * Check every item row. Returns [$items ready for the model, $errors]
     * where $errors is a list of messages ("Row 2: ...").
     */
    private function checkRows(array $rows): array
    {
        if (!$rows) {
            return [[], ['Add at least one medicine.']];
        }

        $medicines = new InventoryMedicine();
        $items  = [];
        $errors = [];
        $seen   = [];

        foreach ($rows as $i => $row) {
            $label    = 'Row ' . ($i + 1) . ': ';
            $medicine = (int) $row['medicine_id'] ? $medicines->find((int) $row['medicine_id']) : null;

            if (!$medicine || $medicine['status'] !== Status::MEDICINE_ACTIVE) {
                $errors[] = $label . 'choose an active medicine.';
            } elseif (isset($seen[$medicine['medicine_id']])) {
                $errors[] = $label . $medicine['name'] . ' is already on this order. Use one row per medicine.';
            }
            if (!preg_match('/^\d+$/', $row['quantity']) || (int) $row['quantity'] < 1 || (int) $row['quantity'] > self::MAX_QUANTITY) {
                $errors[] = $label . 'quantity must be a whole number greater than 0.';
            }
            if (!preg_match('/^\d+(\.\d{1,2})?$/', $row['unit_price']) || (float) $row['unit_price'] > self::MAX_PRICE) {
                $errors[] = $label . 'unit cost must be 0 or more, with at most 2 decimals.';
            }

            if ($medicine) {
                $seen[$medicine['medicine_id']] = true;
            }
            $items[] = [
                'medicine_id' => (int) $row['medicine_id'],
                'quantity'    => (int) $row['quantity'],
                'unit_price'  => (float) $row['unit_price'],
            ];
        }

        return [$items, $errors];
    }

    /**
     * Check the receive form. $posted is keyed by item_id.
     * Returns [$lines for the model, $errors keyed by "item_id.field"].
     */
    private function checkReceiveLines(array $items, array $posted): array
    {
        $batches = new InventoryBatch();
        $today   = date('Y-m-d');
        $lines   = [];
        $errors  = [];

        foreach ($items as $item) {
            $id   = $item['item_id'];
            $line = array_map(fn($v) => trim((string) $v), (array) ($posted[$id] ?? []));

            $batchNumber = $line['batch_number'] ?? '';
            $mfgDate     = $line['manufacture_date'] ?? '';
            $expiryDate  = $line['expiry_date'] ?? '';
            $quantity    = $line['quantity'] ?? '';
            $price       = $line['selling_price'] ?? '';

            if ($batchNumber === '') {
                $errors[$id . '.batch_number'] = 'Batch number is required.';
            } elseif (mb_strlen($batchNumber) > 50) {
                $errors[$id . '.batch_number'] = '50 characters or fewer.';
            } elseif ($batches->batchNumberExists((int) $item['medicine_id'], $batchNumber)) {
                $errors[$id . '.batch_number'] = 'This medicine already has a batch with this number.';
            }

            if (!$this->isDate($mfgDate)) {
                $errors[$id . '.manufacture_date'] = 'Enter the manufacturing date.';
            } elseif ($mfgDate > $today) {
                $errors[$id . '.manufacture_date'] = 'Cannot be in the future.';
            }

            if (!$this->isDate($expiryDate)) {
                $errors[$id . '.expiry_date'] = 'Enter the expiry date.';
            } elseif ($expiryDate <= $today) {
                $errors[$id . '.expiry_date'] = 'Must be in the future.';
            } elseif ($this->isDate($mfgDate) && $expiryDate <= $mfgDate) {
                $errors[$id . '.expiry_date'] = 'Must be after the manufacturing date.';
            }

            // Full receipt in one go: what arrived, at least 1, never more than ordered.
            if (!preg_match('/^\d+$/', $quantity) || (int) $quantity < 1 || (int) $quantity > (int) $item['quantity_ordered']) {
                $errors[$id . '.quantity'] = 'Between 1 and ' . (int) $item['quantity_ordered'] . ' (the quantity ordered).';
            }

            if (!preg_match('/^\d+(\.\d{1,2})?$/', $price) || (float) $price > self::MAX_PRICE) {
                $errors[$id . '.selling_price'] = '0 or more, at most 2 decimals.';
            }

            $lines[$id] = [
                'batch_number'     => $batchNumber,
                'manufacture_date' => $mfgDate,
                'expiry_date'      => $expiryDate,
                'quantity'         => (int) $quantity,
                'selling_price'    => (float) $price,
            ];
        }

        return [$lines, $errors];
    }

    /** True if $value is a real date written as YYYY-MM-DD. */
    private function isDate(string $value): bool
    {
        $date = DateTime::createFromFormat('Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
