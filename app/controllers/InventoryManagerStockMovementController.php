<?php
/**
 * InventoryManagerStockMovementController - the stock log, read only.
 *
 *   index()   GET /InventoryManager/stock-movements
 *             ?date_from=&date_to=&medicine_id=&type=&batch_id=&page=
 *
 * There is no edit or delete action on purpose: stock_changes is the
 * permanent record of every stock change.
 */
class InventoryManagerStockMovementController extends InventoryManagerBaseController
{
    public function index(): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        (new InventoryBatch())->refreshStatuses();

        $type = $this->text('type');
        $filters = [
            'date_from'   => $this->dateOrEmpty($this->text('date_from')),
            'date_to'     => $this->dateOrEmpty($this->text('date_to')),
            'medicine_id' => (int) $this->text('medicine_id') ?: '',
            'type'        => in_array($type, Status::CHANGE_TYPES, true) ? $type : '',
            'batch_id'    => (int) $this->text('batch_id') ?: '',
        ];

        $movements = new InventoryStockMovement();
        $perPage   = InventoryStockMovement::PER_PAGE;
        $total     = $movements->count($filters);
        $pages     = max(1, (int) ceil($total / $perPage));
        $page      = min($pages, max(1, (int) ($_GET['page'] ?? 1)));

        $orders = new InventoryPurchaseOrder();

        $this->render('stock_movement/index', [
            'movements'   => $movements->list($filters, $perPage, ($page - 1) * $perPage),
            'totals'      => $movements->totals($filters),
            'disposals'   => $movements->recentDisposals(3),
            'po_pending'  => $orders->countByStatus(Status::PO_PENDING),
            'po_approved' => $orders->countByStatus(Status::PO_APPROVED),
            'batch'       => $filters['batch_id'] ? (new InventoryBatch())->find($filters['batch_id']) : null,
            'filters'     => $filters,
            'medicines'   => (new InventoryMedicine())->options(),
            'types'       => Status::CHANGE_TYPES,
            'total'       => $total,
            'page'        => $page,
            'pages'       => $pages,
            'per_page'    => $perPage,
            'page_title'  => 'Stock Movements',
            'active_page' => 'stock_movements',
            'page_css'    => 'stock_movements.css',
        ]);
    }

    /** $value if it is a real YYYY-MM-DD date, otherwise '' (filter ignored). */
    private function dateOrEmpty(string $value): string
    {
        $date = DateTime::createFromFormat('Y-m-d', $value);
        return ($date && $date->format('Y-m-d') === $value) ? $value : '';
    }
}
