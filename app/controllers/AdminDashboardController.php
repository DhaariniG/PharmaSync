<?php
/**
 * AdminDashboardController - the Admin's home page.
 *
 *   index()   GET /admin/dashboard
 *
 * Every number is a live count from the SAME model methods the other
 * Admin screens use, so the dashboard always agrees with them. Each card
 * links to the screen it comes from.
 */
class AdminDashboardController extends AdminBaseController
{
    /**
     * The main online order statuses shown on the dashboard, in flow order.
     * Rejected and Cancelled (stopped orders) are only on the Orders screen.
     */
    private const MAIN_ORDER_STATUSES = [
        Status::ORDER_PENDING_REVIEW,
        Status::ORDER_APPROVED,
        Status::ORDER_PREPARING,
        Status::ORDER_READY_FOR_DISPATCH,
        Status::ORDER_READY_FOR_PICKUP,
        Status::ORDER_DISPATCHED,
        Status::ORDER_DELIVERED,
        Status::ORDER_COMPLETED,
    ];

    public function index(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        // Expired -> Expired, empty -> Depleted, so the low-stock count is honest.
        (new InventoryBatch())->refreshStatuses();

        $reports        = new AdminReport();
        $orders         = new AdminOrder();
        $deliveries     = new AdminDelivery();
        $orderCounts    = $orders->countsByStatus();
        $deliveryCounts = $deliveries->countsByStatus();
        $today          = date('Y-m-d');

        $mainOrders = [];
        foreach (self::MAIN_ORDER_STATUSES as $status) {
            $mainOrders[$status] = $orderCounts[$status];
        }

        $this->render('dashboard/index', [
            'users_by_role'      => (new AdminAccount())->activeByRole(),
            'sales_today'        => $reports->salesTotal($today, $today),
            'sales_month'        => $reports->salesTotal(date('Y-m-01'), $today),
            'order_counts'       => $mainOrders,
            'po_pending'         => (new InventoryPurchaseOrder())->countByStatus(Status::PO_PENDING),
            'open_deliveries'    => $deliveries->countOpen(),
            'failed_deliveries'  => $deliveryCounts[Status::DELIVERY_FAILED],
            'low_stock'          => (new InventoryMedicine())->countLowStock(),
            'open_complaints'    => (new AdminFeedback())->countUnresolvedComplaints(),
            'recent_orders'      => $orders->recent(5),
            'recent_logs'        => (new AdminAuditLog())->list([], 5, 0),
            'page_title'         => 'Dashboard',
            'active_page'        => 'dashboard',
            'page_css'           => 'dashboard.css',
        ]);
    }
}
