<?php
/**
 * InventoryManagerAlertController - stock alerts, worked out by SQL every
 * time the page loads (nothing is stored).
 *
 *   lowStock()   Active medicines whose sellable stock is below the
 *                reorder level, or zero
 *   expiry()     batches with stock that expire within the near-expiry
 *                window (Admin setting near_expiry_days),
 *                and expired batches that still hold stock, plus the
 *                "Unsellable, action needed" list (InventoryBatch)
 */
class InventoryManagerAlertController extends InventoryManagerBaseController
{
    /** Rows per page on the low-stock list. */
    private const PER_PAGE = 10;

    /** GET /InventoryManager/low-stock?q=&category_id=&page= */
    public function lowStock(): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        (new InventoryBatch())->refreshStatuses();

        $filters = [
            'q'           => mb_substr($this->text('q'), 0, 100),
            'category_id' => (int) $this->text('category_id') ?: '',
        ];

        $model = new InventoryMedicine();
        $rows  = $model->lowStock($filters);

        // How many rows the model marked critical (empty or under half).
        $critical = count(array_filter($rows, fn($row) => $row['critical']));

        // The list is short, so it is paged in PHP after one query.
        $total = count($rows);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page  = min($pages, max(1, (int) ($_GET['page'] ?? 1)));

        $orders = new InventoryPurchaseOrder();

        $this->render('alert/low_stock', [
            'medicines'   => array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE),
            'critical'    => $critical,
            'open_pos'    => $orders->countByStatus(Status::PO_PENDING) + $orders->countByStatus(Status::PO_APPROVED),
            'filters'     => $filters,
            'categories'  => $model->categories(),
            'total'       => $total,
            'page'        => $page,
            'pages'       => $pages,
            'per_page'    => self::PER_PAGE,
            'page_title'  => 'Low Stock Alerts',
            'active_page' => 'low_stock',
            'page_css'    => 'low_stock_alerts.css',
        ]);
    }

    /** GET /InventoryManager/expiry-alerts?q=&state= */
    public function expiry(): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $batches = new InventoryBatch();
        $batches->refreshStatuses();

        $state = $this->text('state');
        $filters = [
            'q'     => mb_substr($this->text('q'), 0, 100),
            'state' => in_array($state, ['expired', 'soon'], true) ? $state : '',
        ];

        $rows = $batches->expiryAlerts((new SystemSetting())->nearExpiryDays(), $filters);

        // Summary cards count the rows shown.
        $expired = 0;
        $soon    = 0;
        $atRisk  = 0;
        foreach ($rows as $row) {
            if ((int) $row['days_left'] < 0) {
                $expired++;
            } else {
                $soon++;
            }
            $atRisk += (int) $row['quantity'];
        }

        $this->render('alert/expiry', [
            'unsellable'  => $batches->unsellableBatches(),
            'min_shelf_life_days' => InventoryBatch::minShelfLifeDays(),
            'batches'     => $rows,
            'expired'     => $expired,
            'soon'        => $soon,
            'at_risk'     => $atRisk,
            'filters'     => $filters,
            'page_title'  => 'Expiry Alerts',
            'active_page' => 'expiry_alerts',
            'page_css'    => 'expiry_alerts.css',
        ]);
    }
}
