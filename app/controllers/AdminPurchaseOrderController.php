<?php
/**
 * AdminPurchaseOrderController - PO Approvals.
 *
 *   index()     list (status / supplier filter, counts per status, 10 per page)
 *   approve()   POST: Pending -> Approved
 *   reject()    POST: Pending -> Rejected (a note is required)
 *
 * Reading reuses InventoryPurchaseOrder (same tables, no copied SQL).
 * The Admin can never create, edit or receive a purchase order - those
 * routes exist only in the Inventory Manager module.
 */
class AdminPurchaseOrderController extends AdminBaseController
{
    /** Longest rejection note we accept. */
    private const MAX_NOTE = 1000;

    /** GET /admin/purchase-orders?status=&supplier_id=&page= */
    public function index(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        // Pending first: that is what the Admin has to act on.
        $status = $this->text('status', Status::PO_PENDING);
        $filters = [
            'status'      => in_array($status, Status::PO_STATUSES, true) ? $status : '',
            'supplier_id' => (int) $this->text('supplier_id') ?: '',
        ];

        $orders  = new InventoryPurchaseOrder();
        $perPage = InventoryPurchaseOrder::PER_PAGE;
        $total   = $orders->count($filters);
        $pages   = max(1, (int) ceil($total / $perPage));
        $page    = min($pages, max(1, (int) ($_GET['page'] ?? 1)));

        $this->render('purchase-orders/index', [
            'orders'      => $orders->list($filters, $perPage, ($page - 1) * $perPage),
            'counts'      => $orders->countsByStatus(),
            'suppliers'   => (new InventorySupplier())->options(),
            'filters'     => $filters,
            'statuses'    => Status::PO_STATUSES,
            'total'       => $total,
            'page'        => $page,
            'pages'       => $pages,
            'per_page'    => $perPage,
            'page_title'  => 'PO Approvals',
            'active_page' => 'purchase-orders',
            'page_css'    => 'purchase_orders.css',
        ]);
    }

    /** POST /admin/purchase-orders/approve (purchase_id) */
    public function approve(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_ADMIN);

        $purchaseId = (int) $this->text('purchase_id');
        $number     = InventoryPurchaseOrder::number($purchaseId);

        try {
            (new AdminPurchaseOrder())->approve($purchaseId, (int) Session::id(), (string) Session::name());
            $this->flash('success', $number . ' was approved. The Inventory Manager has been notified and can now receive the stock.');
        } catch (RuntimeException $e) {
            $this->flash('error', $e->getMessage());
        } catch (Throwable $e) {
            error_log('Approve PO failed: ' . $e->getMessage());
            $this->flash('error', $number . ' could not be approved. Nothing was changed.');
        }

        $this->back();
    }

    /** POST /admin/purchase-orders/reject (purchase_id, rejection_note) */
    public function reject(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_ADMIN);

        $purchaseId = (int) $this->text('purchase_id');
        $number     = InventoryPurchaseOrder::number($purchaseId);
        $note       = $this->text('rejection_note');

        if ($note === '') {
            $this->flash('error', 'A reason is required to reject ' . $number . '. It is shown to the Inventory Manager.');
            $this->back();
        }
        if (mb_strlen($note) > self::MAX_NOTE) {
            $this->flash('error', 'Keep the rejection reason under ' . self::MAX_NOTE . ' characters.');
            $this->back();
        }

        try {
            (new AdminPurchaseOrder())->reject($purchaseId, (int) Session::id(), (string) Session::name(), $note);
            $this->flash('success', $number . ' was rejected. The Inventory Manager has been notified with your reason.');
        } catch (RuntimeException $e) {
            $this->flash('error', $e->getMessage());
        } catch (Throwable $e) {
            error_log('Reject PO failed: ' . $e->getMessage());
            $this->flash('error', $number . ' could not be rejected. Nothing was changed.');
        }

        $this->back();
    }

    /** Back to the list the Admin came from (keeps the filters). */
    private function back(): void
    {
        header('Location: ' . $this->safeReferer('/admin/purchase-orders'));
        exit;
    }
}
