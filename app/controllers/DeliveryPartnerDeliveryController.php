<?php
/**
 * DeliveryPartnerDeliveryController - the partner's own deliveries.
 *
 *   index()          GET  /deliveryPartner/deliveries?status=&q=&page=   active deliveries
 *   show($id)        GET  /deliveryPartner/deliveries/{id}                details (own only, else 404)
 *   accept($id)      POST /deliveryPartner/deliveries/{id}/accept         Assigned -> Accepted
 *   updateStatus($id) POST /deliveryPartner/deliveries/{id}/status       Accepted -> In_transit
 *   complete($id)    POST /deliveryPartner/deliveries/{id}/complete       In_transit -> Delivered (+ COD)
 *   reportIssue($id) POST /deliveryPartner/deliveries/{id}/issue          -> Failed, with an issue report
 *   history()        GET  /deliveryPartner/history?page=                  my Delivered and Failed
 *
 * No SQL here. The status rules, locks and notifications are in
 * DeliveryPartnerDelivery; this controller checks the form and reports.
 */
class DeliveryPartnerDeliveryController extends DeliveryPartnerBaseController
{
    public function index(): void
    {
        $this->requireRole(Status::ROLE_DELIVERY_PARTNER);

        $status = $this->text('status');
        if (!in_array($status, DeliveryPartnerDelivery::ACTIVE_STATUSES, true)) {
            $status = '';   // unknown value = no filter
        }
        $filters = ['status' => $status, 'q' => mb_substr($this->text('q'), 0, 100)];

        $partnerId = (int) Session::id();
        $model     = new DeliveryPartnerDelivery();
        $total     = $model->countActive($partnerId, $filters);
        $pages     = max(1, (int) ceil($total / DeliveryPartnerDelivery::PER_PAGE));
        $page      = min(max(1, (int) $this->input('page', 1)), $pages);

        $this->render('deliveries.index', [
            'deliveries'  => $model->listActive($partnerId, $filters, DeliveryPartnerDelivery::PER_PAGE, ($page - 1) * DeliveryPartnerDelivery::PER_PAGE),
            'filters'     => $filters,
            'total'       => $total,
            'page'        => $page,
            'pages'       => $pages,
            'page_title'  => 'My Deliveries',
            'active_page' => 'deliveries',
        ]);
    }

    public function show($id): void
    {
        $this->requireRole(Status::ROLE_DELIVERY_PARTNER);

        $model    = new DeliveryPartnerDelivery();
        $delivery = $this->findOr404($model, $id);

        $this->render('order-detail.index', [
            'd'           => $delivery,
            'lines'       => $model->orderLines((int) $delivery['order_id']),
            'issues'      => $model->issues((int) $delivery['delivery_id']),
            'isCod'       => DeliveryPartnerDelivery::isCashOnDelivery($delivery),
            'page_title'  => 'Delivery ' . $delivery['order_reference'],
            'active_page' => 'deliveries',
        ]);
    }

    public function accept($id): void
    {
        $this->requireRole(Status::ROLE_DELIVERY_PARTNER);
        $this->verifyCsrf();

        $delivery = $this->findOr404(new DeliveryPartnerDelivery(), $id);
        $this->run($delivery, function () use ($delivery) {
            (new DeliveryPartnerDelivery())->accept((int) $delivery['delivery_id'], (int) Session::id());
            return 'Delivery accepted. Start it when you leave with the parcel.';
        });
    }

    /** The only status change made here is Accepted -> In_transit; every other jump is refused. */
    public function updateStatus($id): void
    {
        $this->requireRole(Status::ROLE_DELIVERY_PARTNER);
        $this->verifyCsrf();

        $delivery = $this->findOr404(new DeliveryPartnerDelivery(), $id);
        $target   = $this->text('status');

        if ($target !== Status::DELIVERY_IN_TRANSIT) {
            $this->back($delivery, 'error', 'That status change is not allowed here. Use Accept, Confirm completion or Report issue.');
        }

        $this->run($delivery, function () use ($delivery) {
            (new DeliveryPartnerDelivery())->startTransit((int) $delivery['delivery_id'], (int) Session::id());
            return 'Delivery is in transit. The order is Dispatched and the customer was notified.';
        });
    }

    public function complete($id): void
    {
        $this->requireRole(Status::ROLE_DELIVERY_PARTNER);
        $this->verifyCsrf();

        $delivery = $this->findOr404(new DeliveryPartnerDelivery(), $id);

        $receiver    = $this->text('receiver_name');
        $note        = $this->text('note');
        $amountText  = $this->text('cod_amount');
        $discrepancy = $this->text('discrepancy_note');

        // Form checks. The COD rules themselves are in the model, after the lock.
        $error = null;
        if ($receiver === '') {
            $error = 'Enter the name of the person who received the parcel.';
        } elseif (mb_strlen($receiver) > DeliveryPartnerDelivery::RECEIVER_MAX) {
            $error = 'The receiver name can be at most ' . DeliveryPartnerDelivery::RECEIVER_MAX . ' characters.';
        } elseif (mb_strlen($note) > DeliveryPartnerDelivery::NOTES_MAX || mb_strlen($discrepancy) > DeliveryPartnerDelivery::NOTES_MAX) {
            $error = 'Notes can be at most ' . DeliveryPartnerDelivery::NOTES_MAX . ' characters.';
        } elseif ($amountText !== '' && !is_numeric($amountText)) {
            $error = 'The collected amount must be a number, e.g. 527.40.';
        }
        if ($error !== null) {
            $this->back($delivery, 'error', $error);
        }

        $cod = [
            'collected'   => $this->input('cod_collected') === '1',
            'amount'      => $amountText === '' ? null : round((float) $amountText, 2),
            'discrepancy' => $discrepancy,
        ];

        $this->run($delivery, function () use ($delivery, $receiver, $note, $cod) {
            (new DeliveryPartnerDelivery())->complete((int) $delivery['delivery_id'], (int) Session::id(), $receiver, $note, $cod);
            return 'Delivery completed. The order is Delivered and the customer was notified.';
        });
    }

    public function reportIssue($id): void
    {
        $this->requireRole(Status::ROLE_DELIVERY_PARTNER);
        $this->verifyCsrf();

        $delivery    = $this->findOr404(new DeliveryPartnerDelivery(), $id);
        $type        = $this->text('issue_type');
        $description = $this->text('description');

        $error = null;
        if (!in_array($type, Status::ISSUE_TYPES, true)) {
            $error = 'Choose the type of issue.';
        } elseif ($description === '') {
            $error = 'Describe what went wrong.';
        } elseif (mb_strlen($description) > DeliveryPartnerDelivery::NOTES_MAX) {
            $error = 'The description can be at most ' . DeliveryPartnerDelivery::NOTES_MAX . ' characters.';
        }
        if ($error !== null) {
            $this->back($delivery, 'error', $error);
        }

        $this->run($delivery, function () use ($delivery, $type, $description) {
            (new DeliveryPartnerDelivery())->reportIssue((int) $delivery['delivery_id'], (int) Session::id(), $type, $description);
            return 'Issue reported. The delivery is Failed; the pharmacy and the Admin were notified.';
        });
    }

    public function history(): void
    {
        $this->requireRole(Status::ROLE_DELIVERY_PARTNER);

        $partnerId = (int) Session::id();
        $model     = new DeliveryPartnerDelivery();
        $total     = $model->countHistory($partnerId);
        $pages     = max(1, (int) ceil($total / DeliveryPartnerDelivery::PER_PAGE));
        $page      = min(max(1, (int) $this->input('page', 1)), $pages);

        $this->render('delivery-history.index', [
            'deliveries'  => $model->history($partnerId, DeliveryPartnerDelivery::PER_PAGE, ($page - 1) * DeliveryPartnerDelivery::PER_PAGE),
            'total'       => $total,
            'page'        => $page,
            'pages'       => $pages,
            'page_title'  => 'Delivery History',
            'active_page' => 'history',
        ]);
    }

    /* ------------------------------------------------------------------ */

    /** My delivery, or 404 (also when it belongs to another partner). */
    private function findOr404(DeliveryPartnerDelivery $model, $id): array
    {
        $delivery = $model->findForPartner((int) $id, (int) Session::id());
        if ($delivery === null) {
            $this->notFound();
        }
        return $delivery;
    }

    /**
     * Run one action: show its success message, or the rule message
     * (RuntimeException), or a general error; then back to the delivery.
     */
    private function run(array $delivery, callable $action): void
    {
        try {
            $message = $action();
        } catch (RuntimeException $e) {
            $this->back($delivery, 'error', $e->getMessage());
        } catch (Throwable $e) {
            error_log('Delivery Partner action failed: ' . $e->getMessage());
            $this->back($delivery, 'error', 'That could not be saved. Nothing was changed.');
        }
        $this->back($delivery, 'success', $message);
    }

    private function back(array $delivery, string $type, string $message): void
    {
        $this->flash($type, $message);
        $this->redirect('/deliveryPartner/deliveries/' . (int) $delivery['delivery_id']);
    }
}
