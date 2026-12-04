<?php
/** Shared pickup scheduling and rescheduling rules. */
class PickupBooking extends Model
{
    public const ACTIVE = [Status::ORDER_PENDING_REVIEW, Status::ORDER_APPROVED, Status::ORDER_PREPARING, Status::ORDER_READY_FOR_PICKUP];
    public static function canReschedule(array $order): bool
    {
        return $order['delivery_method'] === Status::METHOD_PICKUP && in_array($order['status'], self::ACTIVE, true);
    }

    public function slots(): array
    {
        return pickup_slots();
    }

    public function requireSlot(string $slot): void
    {
        if (!in_array($slot, array_column(pickup_slots(), 'value'), true)) throw new RuntimeException('Please choose a valid pickup date and time.');
    }

    public function reschedule(int $customerId, int $orderId, string $slot): void
    {
        $db = $this->db();
        $db->beginTransaction();
        try {
            $order = $this->fetchOne('SELECT * FROM online_orders WHERE order_id = :id AND customer_id = :customer FOR UPDATE', ['id' => $orderId, 'customer' => $customerId]);
            if (!$order || !self::canReschedule($order)) throw new RuntimeException('This order cannot be rescheduled.');
            $this->requireSlot($slot);
            [$date, $time] = explode(' ', $slot);
            if ($order['pickup_date'] === $date && substr((string) $order['pickup_time'], 0, 5) === $time) throw new RuntimeException('Choose a different pickup slot.');
            // Once packed, the medicines must still have the minimum shelf life
            // on the new collection day (the same rule FEFO used when packing).
            $soonestExpiry = $this->fetchValue(
                'SELECT MIN(b.expiry_date) FROM online_order_items i
                   JOIN stock_batches b ON b.batch_id = i.batch_id
                  WHERE i.order_id = :id',
                ['id' => $orderId]
            );
            if ($soonestExpiry !== null) {
                $lastSafeDay = date('Y-m-d', strtotime($soonestExpiry . ' -' . InventoryBatch::minShelfLifeDays() . ' days'));
                if ($date > $lastSafeDay) {
                    throw new RuntimeException('Your packed medicines must be collected by ' . date('M d, Y', strtotime($lastSafeDay))
                        . '. Choose an earlier slot, or contact the pharmacy.');
                }
            }
            $this->exec('UPDATE online_orders SET pickup_date = :d, pickup_time = :t WHERE order_id = :id', ['d' => $date, 't' => $time, 'id' => $orderId]);
            // If already ready, extend a valid code through the new collection date without resetting failed attempts.
            if ($order['status'] === Status::ORDER_READY_FOR_PICKUP && PickupCode::isCurrent($order)) {
                $this->exec('UPDATE online_orders SET pickup_code_expires_at = GREATEST(pickup_code_expires_at, :expiry) WHERE order_id = :id',
                    ['expiry' => PickupCode::expiry($slot), 'id' => $orderId]);
            }
            (new Notification())->sendToRole(Status::ROLE_PHARMACIST, 'Pickup rescheduled: ' . $order['order_reference'], 'New collection time: ' . dt($slot) . '.');
            (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_ORDER, 'Rescheduled pickup ' . $order['order_reference'] . ' to ' . $slot);
            $db->commit();
        } catch (Throwable $e) { $db->rollBack(); throw $e; }
    }
}
