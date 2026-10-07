<?php
/**
 * InventoryManagerMedicineController - real CRUD for medicines.
 *
 *   index()            list medicines (search, filters, 10 per page)
 *   create()           show the empty Add form
 *   store()            POST: validate, insert, redirect to the list
 *   edit($id)          show the form pre-filled
 *   update($id)        POST: validate, save changes, redirect to the list
 *   deactivate($id)    POST: set status Inactive (soft delete)
 *   reactivate($id)    POST: set status Active again
 *
 * Medicines are never deleted: batches, orders and prescriptions point at
 * them. No SQL here - everything goes through the InventoryMedicine model.
 */
class InventoryManagerMedicineController extends InventoryManagerBaseController
{
    /** Largest allowed unit price (the column is DECIMAL(10,2)). */
    private const MAX_PRICE = 999999.99;

    /** GET /InventoryManager/medicines?q=&category_id=&status=&page= */
    public function index(): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        // Fix expired / empty batch statuses before any stock number is shown.
        (new InventoryBatch())->refreshStatuses();

        // Filters from the GET form. Anything unexpected is ignored.
        $status = $this->text('status');
        $filters = [
            'q'           => mb_substr($this->text('q'), 0, 100),
            'category_id' => (int) $this->text('category_id') ?: '',
            'status'      => in_array($status, Status::MEDICINE_STATUSES, true) ? $status : '',
        ];

        $model   = new InventoryMedicine();
        $perPage = InventoryMedicine::PER_PAGE;
        $total   = $model->countAll($filters);
        $pages   = max(1, (int) ceil($total / $perPage));
        // Clamp so ?page=999 or ?page=-1 still lands on a real page.
        $page    = min($pages, max(1, (int) ($_GET['page'] ?? 1)));

        $this->render('medicine/index', [
            'medicines'       => $model->all($filters, $perPage, ($page - 1) * $perPage),
            'filters'         => $filters,
            'categories'      => $model->categories(),
            'statuses'        => Status::MEDICINE_STATUSES,
            'low_stock_count' => $model->countLowStock(),
            'expiring_count'  => (new InventoryBatch())->countExpiringSoon(),
            'stock_value'     => $model->inventoryValue(),
            'total'           => $total,
            'page'            => $page,
            'pages'           => $pages,
            'per_page'        => $perPage,
            'page_title'      => 'Medicines',
            'active_page'     => 'medicines',
            'page_css'        => 'medicines_list.css',
        ]);
    }

    /** GET /InventoryManager/medicines/create */
    public function create(): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $this->showForm('create', [], []);
    }

    /** POST /InventoryManager/medicines */
    public function store(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $model = new InventoryMedicine();
        [$data, $errors] = $this->readForm($model);

        // Something was wrong: show the form again with the messages,
        // keeping what the user already typed.
        if ($errors) {
            $this->showForm('create', $_POST, $errors);
            return;
        }

        $newId = $model->create($data);
        (new AuditLog())->record(Status::ACTION_CREATE, Status::MODULE_INVENTORY,
            'Added medicine #' . $newId . ' "' . $data['name'] . '"');
        $this->flash('success', 'Medicine "' . $data['name'] . '" was added.');
        $this->redirect('/InventoryManager/medicines');
    }

    /** GET /InventoryManager/medicines/{id}/edit */
    public function edit(string $id): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $medicine = (new InventoryMedicine())->find((int) $id);
        if (!$medicine) {
            $this->notFound();
        }

        $this->showForm('edit', $medicine, []);
    }

    /** POST /InventoryManager/medicines/{id}/update */
    public function update(string $id): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $id    = (int) $id;
        $model = new InventoryMedicine();

        $existing = $model->find($id);
        if (!$existing) {
            $this->notFound();
        }

        [$data, $errors] = $this->readForm($model);

        if ($errors) {
            // Keep the id so the form still posts to the right update URL.
            $this->showForm('edit', $_POST + ['medicine_id' => $id, 'name' => $existing['name']], $errors);
            return;
        }

        $model->update($id, $data);
        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_INVENTORY,
            'Updated medicine #' . $id . ' "' . $data['name'] . '" (status ' . $data['status'] . ')');
        $this->flash('success', 'Medicine "' . $data['name'] . '" was updated.');
        $this->redirect('/InventoryManager/medicines');
    }

    /** POST /InventoryManager/medicines/{id}/deactivate - soft delete */
    public function deactivate(string $id): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $this->changeStatus((int) $id, Status::MEDICINE_INACTIVE,
            'was deactivated. It is hidden from sales but its history is kept.', 'Deactivated');
    }

    /** POST /InventoryManager/medicines/{id}/reactivate */
    public function reactivate(string $id): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $this->changeStatus((int) $id, Status::MEDICINE_ACTIVE, 'is active again.', 'Reactivated');
    }

    /* ------------------------------------------------------------------
     * Private helpers
     * ------------------------------------------------------------------ */

    /**
     * Shared by deactivate() and reactivate(): set the status, write the
     * audit log, go back to the list the user came from (keeps filters).
     */
    private function changeStatus(int $id, string $newStatus, string $message, string $verb): void
    {
        $model    = new InventoryMedicine();
        $medicine = $model->find($id);
        if (!$medicine) {
            $this->notFound();
        }

        $model->setStatus($id, $newStatus);

        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_INVENTORY,
            $verb . ' medicine #' . $id . ' "' . $medicine['name'] . '" (status ' . $newStatus . ')');

        $this->flash('success', 'Medicine "' . $medicine['name'] . '" ' . $message);
        header('Location: ' . $this->safeReferer('/InventoryManager/medicines'));
        exit;
    }

    /** Render the create or edit screen (they share one form). */
    private function showForm(string $mode, array $medicine, array $errors): void
    {
        $this->render('medicine/' . $mode, [
            'medicine'    => $medicine,
            'errors'      => $errors,
            'categories'  => (new InventoryMedicine())->categories(),
            'page_title'  => $mode === 'create' ? 'Add Medicine' : 'Edit Medicine',
            'active_page' => 'medicines',
            'page_css'    => 'medicines_add.css',
        ]);
    }

    /**
     * Read and check the submitted form.
     * Returns [$data, $errors]: $data has real column names ready for the
     * model, $errors is empty when everything is valid.
     */
    private function readForm(InventoryMedicine $model): array
    {
        // Base rules from Controller::validate() (required / int / numeric / max)
        $errors = $this->validate($_POST, [
            'name'          => 'required|max:150',
            'category_id'   => 'required|int',
            'unit_price'    => 'required|numeric',
            'reorder_level' => 'required|int',
            'description'   => 'max:2000',
        ]);

        // Extra checks validate() does not cover
        if (isset($errors['category_id'])) {
            $errors['category_id'] = 'Please choose a category.';   // friendlier than "Category id is required."
        }
        if (!isset($errors['category_id']) &&!$model->categoryExists((int) $_POST['category_id'])) {
            $errors['category_id'] = 'Choose a category from the list.';
        }
        if (!isset($errors['unit_price'])) {
            $price = $this->text('unit_price');
            // Plain decimal only: no exponent (1e999), no hex, no sign tricks.
            if (!preg_match('/^-?\d+(\.\d+)?$/', $price)) {
                $errors['unit_price'] = 'Enter the price as a plain number, e.g. 12.50.';
            } elseif ((float) $price <= 0) {
                $errors['unit_price'] = 'Price must be greater than 0.';
            } elseif ((float) $price > self::MAX_PRICE) {
                $errors['unit_price'] = 'Price cannot be more than ' . number_format(self::MAX_PRICE, 2) . '.';
            } elseif (strlen(explode('.', $price)[1] ?? '') > 2) {
                $errors['unit_price'] = 'Price can have at most 2 decimal places.';
            }
        }
        if (!isset($errors['reorder_level']) && (int) $_POST['reorder_level'] < 0) {
            $errors['reorder_level'] = 'Reorder level cannot be negative.';
        }

        $status = $this->text('status');
        if (!in_array($status, Status::MEDICINE_STATUSES, true)) {
            $errors['status'] = 'Choose a status.';
        }

        // Prescription is a yes/no radio: anything other than "1" counts as No.
        $requiresPrescription = $this->text('requires_prescription') === '1' ? 1 : 0;

        $description = $this->text('description');

        $data = [
            'name'                  => $this->text('name'),
            'category_id'           => (int) $this->text('category_id'),
            'unit_price'            => (float) $this->text('unit_price'),
            'reorder_level'         => (int) $this->text('reorder_level'),
            'description'           => $description === '' ? null : $description,
            'requires_prescription' => $requiresPrescription,
            'status'                => $status,
        ];

        return [$data, $errors];
    }
}
