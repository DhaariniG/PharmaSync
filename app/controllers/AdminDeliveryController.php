<?php
/**
 * AdminDeliveryController - Deliveries: the Admin ASSIGNS and MONITORS.
 *
 *   index()          list (status / partner / dates, counts per status, 10 per page)
 *   detail()         one delivery: order, customer, partner, COD, issues
 *   create()         the Assign screen (was the static "New Shipment" page)
 *   assign()         POST: Pending or Failed -> Assigned to a Delivery Partner
 *   createPending()  POST: add the missing Pending row for a Ready_for_dispatch order
 *   optimize()       extra (SPEC 5): static screen, left as it is
 *
 * Accept, In_transit, Delivered and Failed are done by the Delivery
 * Partner in their own module, never here.
 */
class AdminDeliveryController extends AdminBaseController
{
    /** GET /admin/deliveries?status=&partner_id=&date_from=&date_to=&page= */
    public function index(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $status  = $this->text('status');
        $filters = [
            'status'     => in_array($status, Status::DELIVERY_STATUSES, true) ? $status : '',
            'partner_id' => (int) $this->text('partner_id') ?: '',
            'date_from'  => $this->dateInput('date_from'),
            'date_to'    => $this->dateInput('date_to'),
        ];

        $model   = new AdminDelivery();
        $perPage = AdminDelivery::PER_PAGE;
        $total   = $model->count($filters);
        $pages   = max(1, (int) ceil($total / $perPage));
        $page    = $this->pageNumber($pages);

        $this->render('deliveries/index', [
            'deliveries'    => $model->list($filters, $perPage, ($page - 1) * $perPage),
            'counts'        => $model->countsByStatus(),
            'partners'      => $model->partnerOptions(),
            'missing_count' => count($model->ordersWithoutDelivery()),
            'filters'       => $filters,
            'statuses'      => Status::DELIVERY_STATUSES,
            'total'         => $total,
            'page'          => $page,
            'pages'         => $pages,
            'per_page'      => $perPage,
            'page_title'    => 'Deliveries',
            'active_page'   => 'deliveries',
            'page_css'      => 'deliveries.css',
        ]);
    }

    /** GET /admin/deliveries/detail?id= */
    public function detail(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $model    = new AdminDelivery();
        $delivery = $model->find((int) $this->text('id'));

        if (!$delivery) {
            $this->flash('error', 'That delivery was not found.');
            $this->redirect('/admin/deliveries');
        }

        $this->render('deliveries/detail', [
            'delivery'    => $delivery,
            'cod'         => $model->codPayment((int) $delivery['order_id']),
            'issues'      => $model->issues((int) $delivery['delivery_id']),
            'can_assign'  => in_array($delivery['status'], AdminDelivery::ASSIGNABLE_STATUSES, true),
            'page_title'  => 'Delivery #' . (int) $delivery['delivery_id'],
            'active_page' => 'deliveries',
            'page_css'    => 'deliveries.css',
        ]);
    }

    /** GET /admin/deliveries/create?delivery_id= (the Assign screen) */
    public function create(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);

        $model = new AdminDelivery();

        $this->render('deliveries/create', [
            'assignable'  => $model->assignable(),
            'partners'    => $model->activePartnersWithLoad(),
            'missing'     => $model->ordersWithoutDelivery(),
            'selected_id' => (int) $this->text('delivery_id'),
            'page_title'  => 'Assign Delivery',
            'active_page' => 'deliveries',
            'page_css'    => 'deliveries.css',
        ]);
    }

    /** POST /admin/deliveries/assign (delivery_id, partner_id) */
    public function assign(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_ADMIN);

        $deliveryId = (int) $this->text('delivery_id');
        $partnerId  = (int) $this->text('partner_id');

        if ($deliveryId <= 0 || $partnerId <= 0) {
            $this->flash('error', 'Choose a delivery and a Delivery Partner.');
            $this->redirect('/admin/deliveries/create');
        }

        try {
            $reference = (new AdminDelivery())->assign($deliveryId, $partnerId, (int) Session::id());
            $this->flash('success', 'The delivery for ' . $reference . ' was assigned. The Delivery Partner has been notified.');
            $this->redirect('/admin/deliveries/detail?id=' . $deliveryId);
        } catch (RuntimeException $e) {
            $this->flash('error', $e->getMessage());
        } catch (Throwable $e) {
            error_log('Assign delivery failed: ' . $e->getMessage());
            $this->flash('error', 'The delivery could not be assigned. Nothing was changed.');
        }

        $this->redirect('/admin/deliveries/create?delivery_id=' . $deliveryId);
    }

    /** POST /admin/deliveries/create-pending (order_id) */
    public function createPending(): void
    {
        $this->verifyCsrf();
        $this->requireRole(Status::ROLE_ADMIN);

        try {
            $reference = (new AdminDelivery())->createPending((int) $this->text('order_id'));
            $this->flash('success', 'A Pending delivery record was created for ' . $reference . '. You can assign it now.');
        } catch (RuntimeException $e) {
            $this->flash('error', $e->getMessage());
        } catch (Throwable $e) {
            error_log('Create pending delivery failed: ' . $e->getMessage());
            $this->flash('error', 'The delivery record could not be created. Nothing was changed.');
        }

        $this->redirect('/admin/deliveries/create');
    }

    /** Extra (SPEC 5): static screen, not wired until Step 7. */
    public function optimize(): void
    {
        $this->requireRole(Status::ROLE_ADMIN);
        $this->render('deliveries/optimize', ['user' => $this->currentUser()]);
    }
}
