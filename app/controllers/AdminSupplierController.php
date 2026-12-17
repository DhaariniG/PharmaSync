<?php
/**
 * AdminSupplierController - suppliers, READ ONLY for the Admin.
 *
 *   index()    list (search name / email / phone, status filter, 10 per page)
 *   detail()   one supplier (?id=) and its recent purchase orders
 *
 * Suppliers are added and edited by the Inventory Manager. This controller
 * has no POST action at all. It reuses the Inventory Manager's models
 * instead of copying their SQL.
 */
class AdminSupplierController extends AdminBaseController
{
    /** GET /admin/suppliers?q=&status=&page= */
    public function index(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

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

        $this->render('suppliers/index', [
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
            'page_css'    => 'suppliers.css',
        ]);
    }

    /** GET /admin/suppliers/detail?id= */
    public function detail(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $supplier = (new InventorySupplier())->find((int) $this->text('id'));
        if (!$supplier) {
            $this->notFound();
        }

        $orders = new InventoryPurchaseOrder();
        $filter = ['supplier_id' => (int) $supplier['supplier_id']];

        $this->render('suppliers/detail', [
            'supplier'    => $supplier,
            'orders'      => $orders->list($filter, 10, 0),
            'order_count' => $orders->count($filter),
            'page_title'  => 'Supplier Details',
            'active_page' => 'suppliers',
            'page_css'    => 'suppliers.css',
        ]);
    }
}
