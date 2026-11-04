<?php
/**
 * InventoryManagerDashboardController - the Inventory Manager's home page.
 *
 *   index()   GET /InventoryManager/dashboard
 *
 * Every number is a live count from the same model methods the other
 * screens use, so the dashboard always agrees with them.
 */
class InventoryManagerDashboardController extends InventoryManagerBaseController
{
    public function index(): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $batches = new InventoryBatch();
        $batches->refreshStatuses();

        $medicines = new InventoryMedicine();
        $orders    = new InventoryPurchaseOrder();
        $lowStock  = $medicines->lowStock();

        $this->render('dashboard/index', [
            'cards' => [
                'active_medicines' => $medicines->countAll(['status' => Status::MEDICINE_ACTIVE]),
                'stock_value'      => $medicines->inventoryValue(),
                'low_stock'        => count($lowStock),
                'near_expiry'      => $batches->countExpiringSoon(),
                'expired'          => $batches->summary()['expired'],
                'sellable_units'   => $batches->sellableQuantity(),
                'unsellable_units' => $batches->unsellableQuantity(),
                'unsellable_batches' => $batches->countUnsellable(),
                'po_pending'       => $orders->countByStatus(Status::PO_PENDING),
                'po_approved'      => $orders->countByStatus(Status::PO_APPROVED),
                'requests_pending' => (new InventoryStockRequest())->count(['status' => Status::REQUEST_PENDING]),
            ],
            'low_stock'   => array_slice($lowStock, 0, 5),   // already sorted: lowest stock first
            'movements'   => (new InventoryStockMovement())->list([], 5, 0),
            'user'        => $this->currentUser(),
            'page_title'  => 'Dashboard',
            'active_page' => 'dashboard',
            'page_css'    => 'dashboard.css',
        ]);
    }
}
