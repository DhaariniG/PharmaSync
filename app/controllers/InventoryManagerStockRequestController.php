<?php
/**
 * InventoryManagerStockRequestController - customers' "Notify me when
 * available" requests for out-of-stock medicines.
 *
 *   index()          list (status filter, 10 per page) with current stock
 *   resolve($id)     POST: mark Resolved and notify the customer (only when
 *                    the medicine has sellable stock)
 */
class InventoryManagerStockRequestController extends InventoryManagerBaseController
{
    /** GET /InventoryManager/stock-requests?status=&page= */
    public function index(): void
    {
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        (new InventoryBatch())->refreshStatuses();

        $status  = $this->text('status');
        $filters = ['status' => in_array($status, Status::REQUEST_STATUSES, true) ? $status : ''];

        $model   = new InventoryStockRequest();
        $perPage = InventoryStockRequest::PER_PAGE;
        $total   = $model->count($filters);
        $pages   = max(1, (int) ceil($total / $perPage));
        $page    = min($pages, max(1, (int) ($_GET['page'] ?? 1)));

        $this->render('stock_request/index', [
            'requests'      => $model->list($filters, $perPage, ($page - 1) * $perPage),
            'pending_count' => $model->count(['status' => Status::REQUEST_PENDING]),
            'filters'       => $filters,
            'statuses'      => Status::REQUEST_STATUSES,
            'total'         => $total,
            'page'          => $page,
            'pages'         => $pages,
            'per_page'      => $perPage,
            'page_title'    => 'Stock Requests',
            'active_page'   => 'stock_requests',
            'page_css'      => 'stock_requests.css',
        ]);
    }

    /** POST /InventoryManager/stock-requests/{id}/resolve */
    public function resolve(string $id): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_INVENTORY_MANAGER);

        $model   = new InventoryStockRequest();
        $request = $model->find((int) $id);
        if (!$request) {
            $this->notFound();
        }

        try {
            if ($model->resolve((int) $id, (int) Session::id())) {
                (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_INVENTORY,
                    'Resolved stock request #' . (int) $id . ' for "' . $request['medicine_name'] . '"');
                $this->flash('success', 'Request resolved. The customer is told that ' . $request['medicine_name']
                    . ' is back in stock, unless they switched order messages off.');
            } else {
                $this->flash('error', 'That request was already resolved.');
            }
        } catch (RuntimeException $e) {
            // No sellable stock: a message for the user. Nothing was changed.
            $this->flash('error', $e->getMessage());
        }

        header('Location: ' . $this->safeReferer('/InventoryManager/stock-requests'));
        exit;
    }
}
