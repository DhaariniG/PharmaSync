<?php
/**
 * InventoryManagerSupplierController - suppliers.
 *
 *   index()            list (search name / email / phone, status filter, 10 per page)
 *   create()           empty Add Supplier form
 *   store()            POST: validate, insert, redirect
 *   edit($id)          Edit Supplier form, pre-filled
 *   update($id)        POST: validate, save, redirect
 *   deactivate($id)    POST: set Inactive (soft delete)
 *   reactivate($id)    POST: set Active again
 *
 * Suppliers are never deleted: batches and purchase orders point at them.
 */
class InventoryManagerSupplierController extends InventoryManagerBaseController
{
    /** GET /InventoryManager/suppliers?q=&status=&page= */
    public function index(): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $status = $this->text('status');
        $filters = [
            'q'      => mb_substr($this->text('q'), 0, 100),
            'status' => in_array($status, Status::SUPPLIER_STATUSES, true) ? $status : '',
        ];

        $model   = new InventorySupplier();
        $perPage = InventorySupplier::PER_PAGE;
        $total   = $model->count($filters);
        $pages   = max(1, (int) ceil($total / $perPage));
        $page    = min($pages, max(1, (int) ($_GET['page'] ?? 1)));

        $this->render('supplier/index', [
            'suppliers'   => $model->list($filters, $perPage, ($page - 1) * $perPage),
            'summary'     => $model->summary(),
            'filters'     => $filters,
            'statuses'    => Status::SUPPLIER_STATUSES,
            'total'       => $total,
            'page'        => $page,
            'pages'       => $pages,
            'per_page'    => $perPage,
            'page_title'  => 'Suppliers',
            'active_page' => 'suppliers',
            'page_css'    => 'suppliers_list.css',
        ]);
    }

    /** GET /InventoryManager/suppliers/create */
    public function create(): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $this->showForm('create', ['status' => Status::SUPPLIER_ACTIVE], []);
    }

    /** POST /InventoryManager/suppliers */
    public function store(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $model = new InventorySupplier();
        [$data, $errors] = $this->readForm($model, 0);

        if ($errors) {
            $this->showForm('create', $_POST, $errors);
            return;
        }

        $newId = $model->create($data);
        (new AuditLog())->record(Status::ACTION_CREATE, Status::MODULE_SUPPLIER,
            'Added supplier #' . $newId . ' "' . $data['name'] . '"');

        $this->flash('success', 'Supplier "' . $data['name'] . '" was added.');
        $this->redirect('/InventoryManager/suppliers');
    }

    /** GET /InventoryManager/suppliers/{id}/edit */
    public function edit(string $id): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $supplier = (new InventorySupplier())->find((int) $id);
        if (!$supplier) {
            $this->notFound();
        }

        $this->showForm('edit', $supplier, []);
    }

    /** POST /InventoryManager/suppliers/{id}/update */
    public function update(string $id): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $model    = new InventorySupplier();
        $existing = $model->find((int) $id);
        if (!$existing) {
            $this->notFound();
        }

        [$data, $errors] = $this->readForm($model, (int) $id);

        if ($errors) {
            $this->showForm('edit', $_POST + ['supplier_id' => (int) $id], $errors);
            return;
        }

        $model->update((int) $id, $data);
        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_SUPPLIER,
            'Updated supplier #' . (int) $id . ' "' . $data['name'] . '" (status ' . $data['status'] . ')');

        $this->flash('success', 'Supplier "' . $data['name'] . '" was updated.');
        $this->redirect('/InventoryManager/suppliers');
    }

    /** POST /InventoryManager/suppliers/{id}/deactivate - soft delete */
    public function deactivate(string $id): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $this->changeStatus((int) $id, Status::SUPPLIER_INACTIVE,
            'was deactivated. It no longer appears on new purchase orders.', 'Deactivated');
    }

    /** POST /InventoryManager/suppliers/{id}/reactivate */
    public function reactivate(string $id): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $this->changeStatus((int) $id, Status::SUPPLIER_ACTIVE, 'is active again.', 'Reactivated');
    }

    /* ------------------------------------------------------------------
     * Private helpers
     * ------------------------------------------------------------------ */

    private function changeStatus(int $id, string $newStatus, string $message, string $verb): void
    {
        $model    = new InventorySupplier();
        $supplier = $model->find($id);
        if (!$supplier) {
            $this->notFound();
        }

        $model->setStatus($id, $newStatus);
        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_SUPPLIER,
            $verb . ' supplier #' . $id . ' "' . $supplier['name'] . '" (status ' . $newStatus . ')');

        $this->flash('success', 'Supplier "' . $supplier['name'] . '" ' . $message);
        header('Location: ' . $this->safeReferer('/InventoryManager/suppliers'));
        exit;
    }

    /** Add and Edit share one form (supplier/_form.php). */
    private function showForm(string $mode, array $supplier, array $errors): void
    {
        $this->render('supplier/' . $mode, [
            'supplier'    => $supplier,
            'errors'      => $errors,
            'statuses'    => Status::SUPPLIER_STATUSES,
            'page_title'  => $mode === 'create' ? 'Add Supplier' : 'Edit Supplier',
            'active_page' => 'suppliers',
            'page_css'    => 'suppliers_add.css',
        ]);
    }

    /**
     * Read and check the supplier form. $id is the supplier being edited
     * (0 when adding), so its own name does not count as a duplicate.
     * Returns [$data, $errors].
     */
    private function readForm(InventorySupplier $model, int $id): array
    {
        $data = [
            'name'    => $this->text('name'),
            'email'   => $this->text('email'),
            'phone'   => $this->text('phone'),
            'address' => $this->text('address'),
            'status'  => $this->text('status'),
        ];
        $errors = [];

        if ($data['name'] === '') {
            $errors['name'] = 'Supplier name is required.';
        } elseif ($model->nameTaken($data['name'], $id)) {
            $errors['name'] = 'Another supplier already has this name.';
        }

        if ($data['phone'] === '') {
            $errors['phone'] = 'Phone number is required.';
        } elseif (!preg_match('/^\+?[0-9 ()-]{7,20}$/', $data['phone'])) {
            $errors['phone'] = 'Enter a phone number using digits, spaces, + or -.';
        }

        if ($data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address, or leave it empty.';
        }

        // Lengths must fit the columns (strict SQL mode rejects longer values).
        foreach (InventorySupplier::MAX_LENGTHS as $field => $max) {
            if (!isset($errors[$field]) && mb_strlen($data[$field]) > $max) {
                $errors[$field] = 'Must be ' . $max . ' characters or fewer.';
            }
        }

        if (!in_array($data['status'], Status::SUPPLIER_STATUSES, true)) {
            $errors['status'] = 'Choose a status.';
        }

        // Optional columns are stored as NULL rather than ''.
        $data['email']   = $data['email'] !== '' ? $data['email'] : null;
        $data['address'] = $data['address'] !== '' ? $data['address'] : null;

        return [$data, $errors];
    }
}
