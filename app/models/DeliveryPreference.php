<?php
/** Delivery requests, not promised arrival times. All writes use prepared PDO helpers. */
class DeliveryPreference extends Model
{
    public const SLOTS = ['morning', 'afternoon', 'evening'];
    private const ACTIVE = [Status::ORDER_PENDING_REVIEW, Status::ORDER_APPROVED, Status::ORDER_PREPARING, Status::ORDER_READY_FOR_DISPATCH];

    public static function bounds(): array
    {
        return [date('Y-m-d', strtotime('+1 day')), date('Y-m-d', strtotime('+14 days'))];
    }

    public static function note($value): ?string
    {
        if (!is_string($value) || !preg_match('//u', $value)) throw new RuntimeException('Please enter a valid note.');
        $value = trim($value);
        if (preg_match_all('/./us', $value) > 255) throw new RuntimeException('Notes must not exceed 255 characters.');
        // Store plain text; escape with e() at every HTML output (not twice).
        return $value === '' ? null : $value;
    }

    public static function validate(string $method, array $input): array
    {
        $empty = ['delivery_type' => 'asap', 'preferred_date' => null, 'preferred_slot' => null, 'customer_note' => null];
        if ($method !== Status::METHOD_DELIVERY) return $empty;
        $type = $input['delivery_type'] ?? 'asap';
        if (!in_array($type, ['asap', 'scheduled'], true)) throw new RuntimeException('Choose a valid delivery preference.');
        if ($type === 'asap') return $empty;
        $date = $input['preferred_date'] ?? '';
        $slot = $input['preferred_slot'] ?? '';
        [$min, $max] = self::bounds();
        if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)
            || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))
            || $date < $min || $date > $max) throw new RuntimeException('Choose a delivery date from tomorrow to 14 days ahead.');
        if (!in_array($slot, self::SLOTS, true)) throw new RuntimeException('Choose morning, afternoon or evening.');
        return ['delivery_type' => $type, 'preferred_date' => $date, 'preferred_slot' => $slot, 'customer_note' => self::note($input['customer_note'] ?? '')];
    }

    public const MAX_PROPOSALS = 2;
    private const ACTIVE_SQL = "status IN ('Pending_review','Approved','Preparing','Ready_for_dispatch') AND delivery_method = 'Delivery' AND delivery_type = 'scheduled'";

    public static function canEdit(array $order): bool
    {
        return self::canManage($order) && $order['delivery_status'] === 'pending';
    }

    public static function canManage(array $order): bool
    {
        return $order['delivery_method'] === Status::METHOD_DELIVERY && $order['delivery_type'] === 'scheduled'
            && in_array($order['status'], self::ACTIVE, true)
            && in_array($order['delivery_status'], ['pending', 'confirmed'], true);
    }

    public static function canPropose(array $order): bool
    {
        return self::canManage($order) && (int) ($order['reschedule_count'] ?? 0) < self::MAX_PROPOSALS;
    }

    public static function awaitingResponse(array $order): bool
    {
        return $order['delivery_method'] === Status::METHOD_DELIVERY && $order['delivery_type'] === 'scheduled'
            && in_array($order['status'], self::ACTIVE, true) && $order['delivery_status'] === 'reschedule_proposed';
    }

    public static function readyToDispatch(array $order): bool
    {
        return $order['delivery_type'] === 'asap' ? $order['delivery_status'] === 'pending' : $order['delivery_status'] === 'confirmed';
    }

    public function scheduledOrders(): array
    {
        return $this->fetchAll("SELECT order_id, order_reference, delivery_method, delivery_type, preferred_date, preferred_slot, customer_note, pharmacist_note, delivery_status, status, proposed_date, proposed_slot, proposal_expires_at, reschedule_count
            FROM online_orders WHERE delivery_method = :method AND delivery_type = 'scheduled'
            AND status NOT IN ('Cancelled','Rejected','Completed','Delivered')
            ORDER BY preferred_date, FIELD(preferred_slot,'morning','afternoon','evening'), order_id", ['method' => Status::METHOD_DELIVERY]);
    }

    public function edit(int $customerId, int $id, array $input): void
    {
        $data = self::validate(Status::METHOD_DELIVERY, ['delivery_type' => 'scheduled'] + $input);
        $this->change($id, function (array $order) use ($customerId, $id, $data) {
            if ((int) $order['customer_id'] !== $customerId || !self::canEdit($order)) throw new RuntimeException('This delivery preference can no longer be edited.');
            $this->exec("UPDATE online_orders SET preferred_date = :date, preferred_slot = :slot, customer_note = :note WHERE order_id = :id AND customer_id = :customer AND delivery_status = 'pending' AND " . self::ACTIVE_SQL,
                ['date' => $data['preferred_date'], 'slot' => $data['preferred_slot'], 'note' => $data['customer_note'], 'id' => $id, 'customer' => $customerId]);
            (new Notification())->sendToRole(Status::ROLE_PHARMACIST, 'Delivery preference updated: ' . $order['order_reference'], 'The customer changed their requested date or time window.');
        });
    }

    public function pharmacistDecision(int $id, string $action, array $input): void
    {
        $this->change($id, function (array $order) use ($id, $action, $input) {
            if (!self::canManage($order)) throw new RuntimeException('This delivery preference cannot be changed while awaiting a customer response or after dispatch.');
            if ($action === 'confirm') {
                if ($order['delivery_status'] !== 'pending' || $order['preferred_date'] < date('Y-m-d') || !in_array($order['preferred_slot'], self::SLOTS, true)) throw new RuntimeException('Only a valid pending window can be confirmed.');
                $changed = $this->exec("UPDATE online_orders SET delivery_status = 'confirmed', pharmacist_note = NULL WHERE order_id = :id AND delivery_status = 'pending' AND " . self::ACTIVE_SQL, ['id' => $id]);
                $message = 'Your requested delivery window has been confirmed.';
            } elseif ($action === 'reschedule') {
                if (!self::canPropose($order)) throw new RuntimeException('Only two rescheduling proposals are permitted per order.');
                $data = self::validate(Status::METHOD_DELIVERY, ['delivery_type' => 'scheduled', 'preferred_date' => $input['preferred_date'] ?? '', 'preferred_slot' => $input['preferred_slot'] ?? '']);
                $note = self::note($input['pharmacist_note'] ?? '');
                if ($note === null) throw new RuntimeException('Explain the proposed change in a pharmacist note.');
                if ($data['preferred_date'] === $order['preferred_date'] && $data['preferred_slot'] === $order['preferred_slot']) throw new RuntimeException('Choose a different date or window.');
                $changed = $this->exec("UPDATE online_orders SET proposed_date = :date, proposed_slot = :slot, pharmacist_note = :note, proposal_expires_at = DATE_ADD(NOW(), INTERVAL 48 HOUR), reschedule_count = reschedule_count + 1, delivery_status = 'reschedule_proposed' WHERE order_id = :id AND delivery_status IN ('pending','confirmed') AND reschedule_count < 2 AND " . self::ACTIVE_SQL,
                    ['date' => $data['preferred_date'], 'slot' => $data['preferred_slot'], 'note' => $note, 'id' => $id]);
                $message = 'The pharmacy proposed another delivery window. Respond within 48 hours in My Orders or the order will be cancelled.';
            } else { throw new RuntimeException('Unknown delivery action.'); }
            if ($changed !== 1) throw new RuntimeException('The delivery preference changed. Refresh and try again.');
            if ($action === 'reschedule') {
                // Action-required notices must be visible even if routine updates are muted.
                (new Notification())->send((int) $order['customer_id'], 'Delivery update: ' . $order['order_reference'], $message, null, '/customer/orders/' . $id);
            } else {
                (new Notification())->sendToCustomer((int) $order['customer_id'], 'notify_orders', 'Delivery update: ' . $order['order_reference'], $message);
            }
            (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_ORDER, 'Delivery preference ' . $action . ' for ' . $order['order_reference']);
        });
    }

    public function respond(int $customerId, int $id, string $action, int $proposalNumber): void
    {
        $this->change($id, function (array $order) use ($customerId, $id, $action, $proposalNumber) {
            if ((int) $order['customer_id'] !== $customerId || !self::awaitingResponse($order) || (int) $order['reschedule_count'] !== $proposalNumber) throw new RuntimeException('This proposal is no longer available. Refresh the order.');
            if ($action === 'cancel') {
                $this->cancelProposal($order, false);
                return;
            }
            if ($action === 'accept') {
                if ($order['proposed_date'] < date('Y-m-d') || !in_array($order['proposed_slot'], self::SLOTS, true)) throw new RuntimeException('The proposed date has passed. Decline and request another date or cancel.');
                $set = "preferred_date = proposed_date, preferred_slot = proposed_slot, delivery_status = 'confirmed'";
            } elseif ($action === 'request_new') {
                $set = "delivery_status = 'pending', pharmacist_note = NULL";
            } else { throw new RuntimeException('Unknown proposal response.'); }
            $changed = $this->exec("UPDATE online_orders SET $set, proposed_date = NULL, proposed_slot = NULL, proposal_expires_at = NULL WHERE order_id = :id AND customer_id = :customer AND delivery_status = 'reschedule_proposed' AND proposal_expires_at > NOW() AND reschedule_count = :version AND " . self::ACTIVE_SQL,
                ['id' => $id, 'customer' => $customerId, 'version' => $proposalNumber]);
            if ($changed !== 1) throw new RuntimeException('This proposal expired or changed. Refresh the order.');
            (new Notification())->sendToRole(Status::ROLE_PHARMACIST, 'Delivery response: ' . $order['order_reference'], $action === 'accept' ? 'Customer accepted the proposed window.' : 'Customer declined and requested a new window. Check remaining proposal allowance.');
            (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_ORDER, 'Customer delivery response ' . $action . ' for ' . $order['order_reference']);
        });
    }

    /** Cancel expired proposals using the same transaction and cleanup as a customer decline. */
    public function expireDue(int $limit = 100): int
    {
        $rows = $this->fetchAll("SELECT order_id FROM online_orders WHERE delivery_status = 'reschedule_proposed' AND proposal_expires_at <= NOW() AND " . self::ACTIVE_SQL . " ORDER BY proposal_expires_at LIMIT " . max(1, min(1000, $limit)));
        $count = 0;
        foreach ($rows as $row) {
            $this->change((int) $row['order_id'], function (array $order) use (&$count) {
                if (self::awaitingResponse($order) && $this->cancelProposal($order, true)) $count++;
            });
        }
        return $count;
    }

    private function cancelProposal(array $order, bool $expired): bool
    {
        $id = (int) $order['order_id'];
        $customerId = (int) $order['customer_id'];
        $reason = $expired ? 'Delivery proposal expired after 48 hours.' : 'Customer declined the delivery proposal and cancelled.';
        $allocated = (int) $this->fetchValue('SELECT COUNT(*) FROM online_order_items WHERE order_id = :id AND batch_id IS NOT NULL', ['id' => $id]) > 0;
        $notes = trim(($order['notes'] ?? '') . "\n" . $reason . ($allocated ? ' Stock allocated: pharmacy/inventory manager must inspect and reconcile packed medicines manually; do not dispense.' : ''));
        $comparison = $expired ? '<=' : '>';
        $changed = $this->exec("UPDATE online_orders SET status = 'Cancelled', delivery_status = 'cancelled', notes = :notes, proposed_date = NULL, proposed_slot = NULL, proposal_expires_at = NULL WHERE order_id = :id AND customer_id = :customer AND delivery_status = 'reschedule_proposed' AND proposal_expires_at $comparison NOW() AND " . self::ACTIVE_SQL,
            ['notes' => $notes, 'id' => $id, 'customer' => $customerId]);
        if ($changed !== 1) {
            if ($expired) return false;
            throw new RuntimeException('This proposal expired or changed. Refresh the order.');
        }
        $this->exec("UPDATE payments SET payment_status = 'Failed' WHERE online_order_id = :id AND payment_status = 'Pending'", ['id' => $id]);
        $refunded = $this->exec("UPDATE payments SET payment_status = 'Refunded' WHERE online_order_id = :id AND payment_status = 'Successful'", ['id' => $id]);
        $partners = $this->fetchAll("SELECT DISTINCT delivery_agent_id FROM deliveries WHERE order_id = :id AND delivery_agent_id IS NOT NULL AND status IN ('Assigned','Accepted')", ['id' => $id]);
        $this->exec("UPDATE deliveries SET status = 'Failed', issue_description = :reason WHERE order_id = :id AND status IN ('Pending','Assigned','Accepted','Failed')", ['reason' => $reason, 'id' => $id]);
        $notification = new Notification();
        $title = 'Order cancelled: ' . $order['order_reference'];
        $message = $reason . ($refunded ? ' Online payment refund must be handled manually by the pharmacy.' : '');
        $notification->send($customerId, $title, $message);
        $notification->sendToRole(Status::ROLE_PHARMACIST, $title, $message . ($allocated ? ' Inspect and reconcile allocated medicines manually.' : ''));
        $notification->sendToRole(Status::ROLE_ADMIN, $title, $message);
        if ($allocated) $notification->sendToRole(Status::ROLE_INVENTORY_MANAGER, $title, 'Inspect and reconcile allocated medicines manually. Do not automatically return packed stock to saleable inventory.');
        foreach ($partners as $partner) $notification->send((int) $partner['delivery_agent_id'], $title, 'Do not dispatch this cancelled order.');
        // Background expiry has no logged-in actor; cancellation reason is retained in order notes.
        if (!$expired) (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_ORDER, $reason . ' ' . $order['order_reference']);
        return true;
    }

    private function change(int $id, callable $work): void
    {
        $db = $this->db();
        $db->beginTransaction();
        try {
            $order = $this->fetchOne('SELECT * FROM online_orders WHERE order_id = :id FOR UPDATE', ['id' => $id]);
            if (!$order) throw new RuntimeException('Order not found.');
            $work($order);
            $db->commit();
        } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    }
}
