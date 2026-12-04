<?php
/**
 * PharmacistOrderController - online orders: review, preparing (FEFO),
 * ready, pickup handover, invoice.
 *
 *   index()          GET  /pharmacist/orders?status=&method=&q=&page=
 *   show()           GET  /pharmacist/orders/{id}
 *   approve()        POST /pharmacist/orders/{id}/approve
 *   reject()         POST /pharmacist/orders/{id}/reject          (reason required)
 *   startPreparing() POST /pharmacist/orders/{id}/prepare         (FEFO, one transaction)
 *   reduceLine()     POST /pharmacist/orders/{id}/items/{item}/reduce
 *   removeLine()     POST /pharmacist/orders/{id}/items/{item}/remove
 *   markReady()      POST /pharmacist/orders/{id}/ready
 *   invoice()        GET  /pharmacist/orders/{id}/invoice         (printable)
 *   pickup()         GET  /pharmacist/pickup?q=                   ready pickup orders
 *   handover()       POST /pharmacist/orders/{id}/handover
 *
 * Every rule and transaction is in PharmacistOrder; this controller
 * checks the form, reports the result and writes the audit row.
 */
class PharmacistOrderController extends PharmacistBaseController
{
    public function index(): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);

        $status = (string) $this->input('status', '');
        $method = (string) $this->input('method', '');
        $filters = [
            'status' => in_array($status, Status::ORDER_STATUSES, true) ? $status : '',
            'method' => in_array($method, Status::DELIVERY_METHODS, true) ? $method : '',
            'q'      => mb_substr($this->text('q'), 0, 100),
        ];

        $model = new PharmacistOrder();
        $total = $model->count($filters);
        $pages = max(1, (int) ceil($total / PharmacistOrder::PER_PAGE));
        $page  = min(max(1, (int) $this->input('page', 1)), $pages);

        $this->render('order.index', [
            'orders'          => $model->list($filters, PharmacistOrder::PER_PAGE, ($page - 1) * PharmacistOrder::PER_PAGE),
            'filters'         => $filters,
            'page'            => $page,
            'pages'           => $pages,
            'total'           => $total,
            'page_title'      => 'Online Orders',
            'active_page'     => 'orders',
            'page_css'        => 'orderList.css',
            'container_class' => 'dashboard-container',
        ]);
    }

    public function show($id): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);

        $model = new PharmacistOrder();
        $order = $this->findOr404($model, $id);
        $items = $model->items((int) $order['order_id']);

        $this->render('order.details', [
            'order'           => $order,
            'items'           => $items,
            'shortages'       => in_array($order['status'], PharmacistOrder::ADJUSTABLE, true) ? $model->shortages((int) $order['order_id']) : [],
            'interactions'    => (new PharmacistPrescription())->interactionsAmong(array_column($items, 'medicine_id')),
            'flags'           => (new PharmacistPrescription())->healthFlags($order),
            'rxLines'         => $model->prescriptionLines($order['prescription_id'] === null ? null : (int) $order['prescription_id']),
            'issues'          => $model->deliveryIssues($order['delivery_id'] === null ? null : (int) $order['delivery_id']),
            'paymentIssues'   => (new PaymentIssue())->forOrder((int) $order['order_id']),
            'page_title'      => 'Order ' . $order['order_reference'],
            'active_page'     => 'orders',
            'page_css'        => 'orderDetails.css',
            'container_class' => 'container',
        ]);
    }

    public function approve($id): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);
        $this->verifyCsrf();

        $order = $this->findOr404(new PharmacistOrder(), $id);
        $this->run($order, function () use ($order) {
            (new PharmacistOrder())->approve((int) $order['order_id']);
            $this->audit(Status::ACTION_APPROVE, 'Approved order ' . $order['order_reference']);
            return 'Order approved. The customer was notified.';
        });
    }

    public function reject($id): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);
        $this->verifyCsrf();

        $order  = $this->findOr404(new PharmacistOrder(), $id);
        $reason = $this->text('reason');
        if ($reason === '') {
            $this->back($order, 'error', 'A reason is required to reject an order.');
        }
        if (mb_strlen($reason) > PharmacistOrder::NOTES_MAX) {
            $this->back($order, 'error', 'The reason can be at most ' . PharmacistOrder::NOTES_MAX . ' characters.');
        }

        $this->run($order, function () use ($order, $reason) {
            (new PharmacistOrder())->reject((int) $order['order_id'], $reason);
            $this->audit(Status::ACTION_REJECT, 'Rejected order ' . $order['order_reference']);
            return 'Order rejected. The customer was notified with your reason.';
        });
    }

    public function startPreparing($id): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);
        $this->verifyCsrf();

        $order = $this->findOr404(new PharmacistOrder(), $id);
        try {
            $result = (new PharmacistOrder())->startPreparing((int) $order['order_id'], (int) Session::id());
        } catch (RuntimeException $e) {
            $this->back($order, 'error', $e->getMessage());
        } catch (Throwable $e) {
            error_log('Start preparing failed: ' . $e->getMessage());
            $this->back($order, 'error', 'Preparing could not start. Nothing was changed.');
        }

        if (!$result['ok']) {
            // The stock exists but the shelf-life rule holds it back: say so,
            // so the pharmacist does not look for a shortage that is not there.
            if ($result['near_expiry_only']) {
                $this->back($order, 'error', 'Some stock is too close to expiry to sell (less than '
                    . InventoryBatch::minShelfLifeDays() . ' days left).');
            }
            $parts = [];
            foreach ($result['shortages'] as $s) {
                $parts[] = $s['medicine_name'] . ' short by ' . $s['short'] . ' (ordered ' . $s['quantity'] . ', in stock ' . $s['stock'] . ')';
            }
            $this->back($order, 'error', 'Not enough stock, nothing was changed: ' . implode('; ', $parts)
                . '. Reduce or remove the short lines below, then try again.');
        }

        $this->audit(Status::ACTION_UPDATE, 'Started preparing order ' . $order['order_reference'] . ' (FEFO stock allocated)');
        $this->back($order, 'success', 'Stock allocated (FEFO). Use the packing list below. The customer was notified.');
    }

    public function reduceLine($id, $itemId): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);
        $this->verifyCsrf();

        $order    = $this->findOr404(new PharmacistOrder(), $id);
        $quantity = (int) $this->input('quantity', 0);

        $this->run($order, function () use ($order, $itemId, $quantity) {
            $text = (new PharmacistOrder())->reduceLine((int) $order['order_id'], (int) $itemId, $quantity);
            $this->audit(Status::ACTION_UPDATE, 'Order ' . $order['order_reference'] . ': ' . $text);
            return $this->lineChangedMessage($order, $text);
        });
    }

    public function removeLine($id, $itemId): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);
        $this->verifyCsrf();

        $order = $this->findOr404(new PharmacistOrder(), $id);
        $this->run($order, function () use ($order, $itemId) {
            $text = (new PharmacistOrder())->removeLine((int) $order['order_id'], (int) $itemId);
            $this->audit(Status::ACTION_UPDATE, 'Order ' . $order['order_reference'] . ': ' . $text);
            return $this->lineChangedMessage($order, $text);
        });
    }

    public function markReady($id): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);
        $this->verifyCsrf();

        $order = $this->findOr404(new PharmacistOrder(), $id);
        $this->run($order, function () use ($order) {
            (new PharmacistOrder())->markReady((int) $order['order_id']);
            $isPickup = $order['delivery_method'] === Status::METHOD_PICKUP;
            $this->audit(Status::ACTION_UPDATE, 'Order ' . $order['order_reference'] . ' marked ready for ' . ($isPickup ? 'pickup' : 'dispatch'));
            return $isPickup
                ? 'Ready for pickup. The customer was notified.'
                : 'Ready for dispatch. A delivery record was created and the Admin was notified to assign a partner.';
        });
    }

    public function invoice($id): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);

        $model = new PharmacistOrder();
        $order = $this->findOr404($model, $id);
        if (in_array($order['status'], [Status::ORDER_REJECTED, Status::ORDER_CANCELLED], true)) {
            $this->back($order, 'error', 'There is no invoice for a rejected or cancelled order.');
        }

        $this->renderBare('order.invoice', [
            'order' => $order,
            'items' => $model->items((int) $order['order_id']),
        ]);
    }

    public function pickup(): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);

        $q = mb_substr($this->text('q'), 0, 100);

        $this->render('order.pickup', [
            'orders'          => (new PharmacistOrder())->readyPickups($q),
            'q'               => $q,
            'page_title'      => 'Pickup Handover',
            'active_page'     => 'pickup',
            'page_css'        => 'processOrder.css',
            'container_class' => 'container',
        ]);
    }

    public function handover($id): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);
        $this->verifyCsrf();

        $order          = $this->findOr404(new PharmacistOrder(), $id);
        $representative = mb_substr($this->text('representative'), 0, 100);

        try {
            $result = (new PharmacistOrder())->handover((int) $order['order_id'], (int) Session::id(), $representative, $this->text('pickup_code'));
        } catch (RuntimeException $e) {
            $this->flash('error', $e->getMessage());
            $this->redirect('/pharmacist/pickup');
        } catch (Throwable $e) {
            error_log('Handover failed: ' . $e->getMessage());
            $this->flash('error', 'The handover could not be saved. Nothing was changed.');
            $this->redirect('/pharmacist/pickup');
        }

        $collectedBy = $representative !== '' ? ' to ' . $representative : '';
        if ($result['paid_online']) {
            $this->audit(Status::ACTION_UPDATE, 'Order handed over (paid online): ' . $order['order_reference'] . $collectedBy);
            $this->flash('success', 'Order ' . $order['order_reference'] . ' handed over. Paid online, nothing to collect.');
        } else {
            $this->audit(Status::ACTION_UPDATE, 'Handed over order ' . $order['order_reference'] . $collectedBy . '; cash collected');
            $this->flash('success', 'Order ' . $order['order_reference'] . ' handed over and payment recorded.');
        }
        $this->redirect('/pharmacist/pickup');
    }

    /* ------------------------------------------------------------------ */

    /** A paid order's payment does not change: a refund is flagged instead. */
    /**
     * POST /pharmacist/orders/{id}/repick (reason, damaged)
     * Undo the packing of an order still in the pharmacy and send it back
     * to Approved, so "Start preparing" picks fresh batches. Used when a
     * handover or dispatch was blocked by the shelf-life check, or the pack
     * is damaged ("damaged" ticked = the medicines are written off).
     */
    public function repick($id): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);
        $this->verifyCsrf();

        $order   = $this->findOr404(new PharmacistOrder(), $id);
        $reason  = $this->text('reason');
        $damaged = $this->text('damaged') === '1';
        $this->run($order, function () use ($order, $reason, $damaged) {
            $result = (new PharmacistOrder())->repick((int) $order['order_id'], (int) Session::id(), $damaged, $reason);
            $this->audit(Status::ACTION_UPDATE, 'Re-pick of ' . $order['order_reference'] . ' (' . $result['units']
                . ' units ' . ($damaged ? 'written off' : 'returned to stock') . '): ' . $reason);
            return 'The packed medicines were ' . ($damaged ? 'written off' : 'returned to stock')
                . '. The order is Approved again: press "Start preparing" to pick fresh stock.';
        });
    }

    /**
     * POST /pharmacist/orders/{id}/cancel-packed (reason, damaged)
     * Cancel a packed order that is still in the pharmacy (e.g. the
     * customer never collected it). Stock is released, the payment settled.
     */
    public function cancelPacked($id): void
    {
        $this->requireRole(Status::ROLE_PHARMACIST);
        $this->verifyCsrf();

        $order   = $this->findOr404(new PharmacistOrder(), $id);
        $reason  = $this->text('reason');
        $damaged = $this->text('damaged') === '1';
        $this->run($order, function () use ($order, $reason, $damaged) {
            $result = (new PharmacistOrder())->cancelPacked((int) $order['order_id'], (int) Session::id(), $damaged, $reason);
            $this->audit(Status::ACTION_UPDATE, 'Cancelled packed order ' . $order['order_reference'] . ' (' . $result['units']
                . ' units ' . ($damaged ? 'written off' : 'returned to stock') . '): ' . $reason);
            return 'Order cancelled. The medicines were ' . ($damaged ? 'written off' : 'returned to stock') . '.'
                . ($result['refunded'] > 0 ? ' A refund of ' . money($result['refunded']) . ' is now on Admin > Payment Issues.' : '');
        });
    }

    private function lineChangedMessage(array $order, string $text): string
    {
        if ($order['payment_status'] === Status::PAYMENT_SUCCESSFUL) {
            return $text . '. Total updated and the refund due is shown under Payment; the customer was notified.';
        }
        return $text . '. Total and payment updated; the customer was notified.';
    }

    private function findOr404(PharmacistOrder $model, $id): array
    {
        $order = $model->find((int) $id);
        if ($order === null) {
            $this->notFound();
        }
        return $order;
    }

    /**
     * Run one action: show its success message, or the rule message
     * (RuntimeException), or a general error; then back to the order.
     */
    private function run(array $order, callable $action): void
    {
        try {
            $message = $action();
        } catch (RuntimeException $e) {
            $this->back($order, 'error', $e->getMessage());
        } catch (Throwable $e) {
            error_log('Pharmacist order action failed: ' . $e->getMessage());
            $this->back($order, 'error', 'That could not be saved. Nothing was changed.');
        }
        $this->back($order, 'success', $message);
    }

    private function back(array $order, string $type, string $message): void
    {
        $this->flash($type, $message);
        $this->redirect('/pharmacist/orders/' . (int) $order['order_id']);
    }

    private function audit(string $action, string $description): void
    {
        (new AuditLog())->record($action, Status::MODULE_ORDER, $description);
    }
}
