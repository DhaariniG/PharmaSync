<?php
/**
 * AdminOrderController - Orders, MONITOR ONLY for the Admin.
 *
 *   index()    two tabs: online orders (filters, counts per status) and
 *              counter sales (physical_orders), 10 per page
 *   detail()   one online order: customer, items, payments, delivery
 *   create(), urgent()   extras (SPEC 5): static screens, left as they are
 *
 * There is no POST action here: orders are changed by the Pharmacist,
 * the Customer and the Delivery Partner in their own modules.
 */
class AdminOrderController extends AdminBaseController
{
    /** GET /admin/orders?tab=&status=&method=&date_from=&date_to=&q=&page= */
    public function index(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $tab    = $this->text('tab') === 'counter' ? 'counter' : 'online';
        $status = $this->text('status');
        $method = $this->text('method');

        $filters = [
            'tab'       => $tab,
            'status'    => in_array($status, Status::ORDER_STATUSES, true) ? $status : '',
            'method'    => in_array($method, Status::DELIVERY_METHODS, true) ? $method : '',
            'date_from' => $this->dateInput('date_from'),
            'date_to'   => $this->dateInput('date_to'),
            'q'         => mb_substr($this->text('q'), 0, 100),
        ];

        $model   = new AdminOrder();
        $perPage = AdminOrder::PER_PAGE;

        if ($tab === 'counter') {
            $total = $model->countCounterSales($filters);
        } else {
            $total = $model->count($filters);
        }
        $pages  = max(1, (int) ceil($total / $perPage));
        $page   = $this->pageNumber($pages);
        $offset = ($page - 1) * $perPage;

        $this->render('orders/index', [
            'orders'        => $tab === 'online' ? $model->list($filters, $perPage, $offset) : [],
            'counter_sales' => $tab === 'counter' ? $model->counterSales($filters, $perPage, $offset) : [],
            'counts'        => $model->countsByStatus(),
            'filters'       => $filters,
            'statuses'      => Status::ORDER_STATUSES,
            'methods'       => Status::DELIVERY_METHODS,
            'total'         => $total,
            'page'          => $page,
            'pages'         => $pages,
            'per_page'      => $perPage,
            'page_title'    => 'Orders',
            'active_page'   => 'orders',
            'page_css'      => 'orders.css',
        ]);
    }

    /** GET /admin/orders/detail?id= */
    public function detail(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $orderId = (int) $this->text('id');
        $model   = new AdminOrder();
        $order   = $model->find($orderId);

        // An unknown id (also the extras' old sample links like ?id=ORD-9021)
        // goes back to the list with a message instead of a broken page.
        if (!$order) {
            $this->flash('error', 'That order was not found.');
            $this->redirect('/admin/orders');
        }

        $deliveries = new AdminDelivery();
        $delivery   = $deliveries->findByOrder($orderId);

        $this->render('orders/detail', [
            'order'       => $order,
            'items'       => $model->items($orderId),
            'payments'    => $model->payments($orderId),
            'delivery'    => $delivery,
            'issues'      => $delivery ? $deliveries->issues((int) $delivery['delivery_id']) : [],
            'page_title'  => 'Order ' . $order['order_reference'],
            'active_page' => 'orders',
            'page_css'    => 'orders.css',
        ]);
    }

    /** Extra (SPEC 5): static screen, not wired until Step 7. */
    public function create(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);
        $this->render('orders/create', ['user' => $this->currentUser()]);
    }

    /** Extra (SPEC 5): static screen, not wired until Step 7. */
    public function urgent(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);
        $this->render('orders/urgent', ['user' => $this->currentUser()]);
    }
}
