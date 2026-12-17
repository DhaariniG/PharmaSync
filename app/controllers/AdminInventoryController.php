<?php
/**
 * AdminInventoryController - medicines and stock, READ ONLY for the Admin.
 *
 *   index()    list (search, status, "low stock only", 10 per page)
 *   detail()   one medicine (?id=): its batches and recent stock movements
 *
 * Stock numbers use InventoryBatch::sellableSql() (the same rule as the
 * Inventory Manager screens). This controller has no POST action at all.
 */
class AdminInventoryController extends AdminBaseController
{
    /** GET /admin/inventory?q=&status=&stock=&page= */
    public function index(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        // Keep statuses honest before showing stock (expired -> Expired, empty -> Depleted).
        (new InventoryBatch())->refreshStatuses();

        $status = $this->text('status');
        $filters = [
            'q'      => mb_substr($this->text('q'), 0, 100),
            'status' => in_array($status, Status::MEDICINE_STATUSES, true) ? $status : '',
            'stock'  => $this->text('stock') === 'low' ? 'low' : '',
        ];

        $model   = new AdminInventory();
        $perPage = AdminInventory::PER_PAGE;
        $total   = $model->count($filters);
        $pages   = max(1, (int) ceil($total / $perPage));
        $page    = min($pages, max(1, (int) ($_GET['page'] ?? 1)));

        $this->render('inventory/index', [
            'medicines'   => $model->list($filters, $perPage, ($page - 1) * $perPage),
            'summary'     => [
                'low_stock'   => (new InventoryMedicine())->countLowStock(),
                'expiring'    => (new InventoryBatch())->countExpiringSoon(),
                'stock_value' => (new InventoryMedicine())->inventoryValue(),
            ],
            'near_expiry_days' => (new SystemSetting())->nearExpiryDays(),
            'filters'     => $filters,
            'statuses'    => Status::MEDICINE_STATUSES,
            'total'       => $total,
            'page'        => $page,
            'pages'       => $pages,
            'per_page'    => $perPage,
            'page_title'  => 'Inventory',
            'active_page' => 'inventory',
            'page_css'    => 'inventory.css',
        ]);
    }

    /** GET /admin/inventory/detail?id= */
    public function detail(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        (new InventoryBatch())->refreshStatuses();

        $medicine = (new AdminInventory())->find((int) $this->text('id'));
        if (!$medicine) {
            $this->notFound();
        }
        $filter = ['medicine_id' => (int) $medicine['medicine_id']];

        $this->render('inventory/detail', [
            'medicine'    => $medicine,
            'batches'     => (new InventoryBatch())->list($filter, 50, 0),
            'movements'   => (new InventoryStockMovement())->list($filter, 10, 0),
            'page_title'  => 'Inventory Detail',
            'active_page' => 'inventory',
            'page_css'    => 'inventory.css',
        ]);
    }
}
