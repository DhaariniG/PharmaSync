<?php
/**
 * InventoryManagerSupplierReturnController - stock sent back to suppliers.
 *
 *   index()    list past returns (supplier / reason filter, 10 per page)
 *   create()   return form (?batch_id= pre-selects a batch)
 *   store()    POST: validate, save the return (reduces stock, logs it)
 */
class InventoryManagerSupplierReturnController extends InventoryManagerBaseController
{
    /** GET /InventoryManager/supplier-returns?supplier_id=&reason=&page= */
    public function index(): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $reason = $this->text('reason');
        $filters = [
            'supplier_id' => (int) $this->text('supplier_id') ?: '',
            'reason'      => in_array($reason, Status::RETURN_REASONS, true) ? $reason : '',
        ];

        $model   = new InventorySupplierReturn();
        $perPage = InventorySupplierReturn::PER_PAGE;
        $total   = $model->count($filters);
        $pages   = max(1, (int) ceil($total / $perPage));
        $page    = min($pages, max(1, (int) ($_GET['page'] ?? 1)));

        $this->render('supplier_return/index', [
            'returns'     => $model->list($filters, $perPage, ($page - 1) * $perPage),
            'filters'     => $filters,
            'suppliers'   => (new InventorySupplier())->options(),
            'reasons'     => Status::RETURN_REASONS,
            'total'       => $total,
            'page'        => $page,
            'pages'       => $pages,
            'per_page'    => $perPage,
            'page_title'  => 'Supplier Returns',
            'active_page' => 'supplier_returns',
            'page_css'    => 'supplier_returns_list.css',
        ]);
    }

    /** GET /InventoryManager/supplier-returns/create?batch_id= */
    public function create(): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        (new InventoryBatch())->refreshStatuses();

        $this->showForm(['batch_id' => (int) $this->text('batch_id') ?: ''], []);
    }

    /** POST /InventoryManager/supplier-returns */
    public function store(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $batchId  = (int) $this->text('batch_id');
        $quantity = $this->text('quantity');
        $reason   = $this->text('reason');
        $notes    = $this->text('notes');
        $errors   = [];

        $batch = $batchId ? (new InventoryBatch())->find($batchId) : null;
        if (!$batch || (int) $batch['quantity'] < 1) {
            $errors['batch_id'] = 'Choose a batch that still has stock.';
        }
        if (!preg_match('/^\d+$/', $quantity) || (int) $quantity < 1) {
            $errors['quantity'] = 'Quantity must be a whole number greater than 0.';
        } elseif ($batch && (int) $quantity > (int) $batch['quantity']) {
            $errors['quantity'] = 'You cannot return more than the batch holds (' . (int) $batch['quantity'] . ' units).';
        }
        if (!in_array($reason, Status::RETURN_REASONS, true)) {
            $errors['reason'] = 'Choose a reason.';
        }
        if (mb_strlen($notes) > 500) {
            $errors['notes'] = 'Keep the notes under 500 characters.';
        }

        if ($errors) {
            $this->showForm($_POST, $errors);
            return;
        }

        try {
            $returnId = (new InventorySupplierReturn())->create($batchId, (int) $quantity, $reason, $notes, (int) Session::id());
        } catch (RuntimeException $e) {
            // e.g. the batch quantity changed since the form was opened.
            $this->showForm($_POST, ['quantity' => $e->getMessage()]);
            return;
        } catch (Throwable $e) {
            error_log('Supplier return failed: ' . $e->getMessage());
            $this->showForm($_POST, ['form' => 'The return could not be saved. Nothing was changed. Please try again.']);
            return;
        }

        (new AuditLog())->record(Status::ACTION_CREATE, Status::MODULE_INVENTORY,
            'Supplier return #' . $returnId . ': ' . (int) $quantity . ' units of batch ' . $batch['batch_number']
            . ' (' . $batch['medicine_name'] . ') to ' . $batch['supplier_name'] . ', reason ' . $reason);

        $this->flash('success', (int) $quantity . ' units of batch ' . $batch['batch_number']
            . ' returned to ' . $batch['supplier_name'] . '.');
        $this->redirect('/InventoryManager/supplier-returns');
    }

    private function showForm(array $old, array $errors): void
    {
        $this->render('supplier_return/create', [
            'old'         => $old,
            'errors'      => $errors,
            'batches'     => (new InventorySupplierReturn())->returnableBatches(),
            'reasons'     => Status::RETURN_REASONS,
            'page_title'  => 'Supplier Returns',
            'active_page' => 'supplier_returns',
            'page_css'    => 'supplier_returns_add.css',
        ]);
    }
}
