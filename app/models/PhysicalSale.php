<?php
/**
 * PhysicalSale - counter (walk-in) sales made by a pharmacist.
 */
class PhysicalSale extends Model
{
    public string $error = '';

    /** The labels a counter sale can have (worked out by STATUS_SQL, not a database ENUM). */
    public const LABEL_COMPLETED = 'Completed';
    public const LABEL_CANCELLED = 'Cancelled';
    public const LABEL_REFUNDED  = 'Refunded';

    /** What a sale with no customer record (or the Walk-in row) shows as its customer. */
    public const WALK_IN_LABEL = 'Walk-in Customer';

    /*
     * The customer of a sale (NIC change, D5/D11): physical_orders.customer_id
     * points at the customer record, or at the Walk-in row. Old sales (before
     * the change) have NULL there and are shown as Walk-in too. The typed
     * customer_name is kept as an optional extra ("name given").
     */
    private const CUSTOMER_JOIN = ' LEFT JOIN users c ON c.user_id = po.customer_id ';
    private const CUSTOMER_COLUMNS = 'c.full_name AS customer_record_name, c.nic AS customer_nic, c.is_walk_in AS customer_is_walk_in';

    /*
     * The sale's label for the screens. A refunded payment means the sale
     * was undone; cancelSale() writes "[Refunded: ..." or "[Cancelled: ..."
     * into the notes, which tells the two apart. Every query that uses this
     * must pass :refunded_status => Status::PAYMENT_REFUNDED.
     * Public so the customer's own "Counter purchases" (CustomerCounterPurchase)
     * uses the very same rule instead of a copy. It needs the aliases po and p.
     */
    public const STATUS_SQL = "CASE
            WHEN p.payment_status = :refunded_status THEN
                CASE WHEN po.notes LIKE '%[Refunded:%' THEN '" . self::LABEL_REFUNDED . "' ELSE '" . self::LABEL_CANCELLED . "' END
            ELSE '" . self::LABEL_COMPLETED . "'
        END";

    /**
     * Active medicines that can be sold now, with their sellable stock. The
     * pharmacist picks the medicine; the batches are chosen by FEFO when the
     * sale is saved, so nobody can sell a later batch before an earlier one.
     */
    public function getAvailableStock(): array
    {
        return $this->fetchAll(
            "SELECT m.medicine_id, m.name, m.description, m.unit_price, m.requires_prescription,
                    " . InventoryBatch::medicineStockSql() . " AS stock
               FROM medicines m
              WHERE m.status = :medicine_status
                AND " . InventoryBatch::medicineStockSql() . " > 0
              ORDER BY m.name ASC",
            ['medicine_status' => Status::MEDICINE_ACTIVE]
        );
    }

    public function getAllPhysicalSales(): array
    {
        $rows = $this->fetchAll(
            "SELECT po.order_id, po.customer_name, po.total_amount, po.notes, po.sale_date,
                    " . self::STATUS_SQL . " AS status,
                    u.full_name AS pharmacist_name,
                    p.payment_method, " . self::CUSTOMER_COLUMNS . "
               FROM physical_orders po
               JOIN users u ON po.pharmacist_id = u.user_id
               LEFT JOIN payments p ON po.order_id = p.physical_order_id
               " . self::CUSTOMER_JOIN . "
              ORDER BY po.order_id DESC",
            ['refunded_status' => Status::PAYMENT_REFUNDED]
        );

        return array_map(fn(array $row) => self::withCustomerLabel($row), $rows);
    }

    public function getOrderDetails(int $orderId): ?array
    {
        $order = $this->fetchOne(
            "SELECT po.*,
                    " . self::STATUS_SQL . " AS status,
                    u.full_name AS pharmacist_name,
                    p.payment_method, " . self::CUSTOMER_COLUMNS . ",
                    cp.patient_name, cp.doctor_name, cp.prescription_date
               FROM physical_orders po
               JOIN users u ON po.pharmacist_id = u.user_id
               LEFT JOIN payments p ON po.order_id = p.physical_order_id
               " . self::CUSTOMER_JOIN . "
               LEFT JOIN counter_prescriptions cp ON cp.physical_order_id = po.order_id
              WHERE po.order_id = :order_id",
            ['order_id' => $orderId, 'refunded_status' => Status::PAYMENT_REFUNDED]
        );

        if ($order === null) {
            return null;
        }
        $order = self::withCustomerLabel($order);

        $order['items'] = $this->fetchAll(
            "SELECT poi.*, m.name AS medicine_name, sb.batch_number
               FROM physical_order_items poi
               JOIN medicines m ON poi.medicine_id = m.medicine_id
               JOIN stock_batches sb ON poi.batch_id = sb.batch_id
              WHERE poi.order_id = :order_id
              ORDER BY poi.item_id",
            ['order_id' => $orderId]
        );

        return $order;
    }

    /**
     * Save a counter sale in ONE transaction.
     *
     * NIC change (Stage 6), only two things are new; stock (FEFO), items and
     * payment are exactly as before:
     *   $customerId  the customer record, or the Walk-in row (the controller
     *                always passes one; it is never typed as a number)
     *   $rx          ['patient_name', 'doctor_name', 'prescription_date'] for
     *                a sale with a prescription-only item (decision C5): all
     *                three are REQUIRED then, and saved in counter_prescriptions
     *                in the same transaction. Ignored for an OTC-only sale.
     */
    public function createSale(int $pharmacistId, string $customerName, array $items, string $paymentMethod, string $notes,
                               int $customerId, array $rx): ?int
    {
        $db = $this->db();

        try {
            $db->beginTransaction();

            $stock = new InventoryBatch();   // the shared FEFO code, also used by online preparing
            $plan  = [];
            $total = 0.00;
            $seen  = [];                     // prescription medicines the pharmacist ticked

            // 1. Check every medicine and lock its batches before changing anything.
            foreach ($items as $item) {
                $medicine = $this->fetchOne(
                    'SELECT medicine_id, name, unit_price, requires_prescription
                       FROM medicines WHERE medicine_id = :id AND status = :active',
                    ['id' => $item['medicine_id'], 'active' => Status::MEDICINE_ACTIVE]
                );
                if ($medicine === null) {
                    throw new RuntimeException('One of the selected medicines does not exist or is no longer active.');
                }

                // Checked here on the server: a browser's "required" can be skipped.
                if ((int) $medicine['requires_prescription'] === 1) {
                    if (empty($item['prescription_seen'])) {
                        throw new RuntimeException('Tick "I have seen the prescription" for ' . $medicine['name'] . '.');
                    }
                    $seen[] = $medicine['name'];
                }

                $batches   = $stock->lockSellableBatches((int) $medicine['medicine_id']);
                $available = array_sum(array_map('intval', array_column($batches, 'quantity')));
                if ($available < $item['quantity']) {
                    throw new RuntimeException('Only ' . $available . ' of ' . $medicine['name'] . ' can be sold right now.');
                }

                $total += $item['quantity'] * (float) $medicine['unit_price'];
                $plan[] = ['item' => $item, 'medicine' => $medicine, 'batches' => $batches];
            }

            // A prescription item needs the patient, the doctor and the date,
            // checked here on the server for every such sale (decision C5).
            if ($seen && (trim($rx['patient_name'] ?? '') === '' || trim($rx['doctor_name'] ?? '') === ''
                          || trim($rx['prescription_date'] ?? '') === '')) {
                throw new RuntimeException('This sale has a prescription item: enter the patient name, doctor name and prescription date.');
            }

            // The tick is saved in the sale's notes: the table has no column for it.
            if ($seen) {
                $notes = trim($notes . ' Prescription seen: ' . implode(', ', $seen) . '.');
            }

            $orderId = $this->insertRow([
                'pharmacist_id' => $pharmacistId,
                'customer_id'   => $customerId,
                'customer_name' => $customerName !== '' ? $customerName : self::WALK_IN_LABEL,
                'total_amount'  => $total,
                'notes'         => $notes !== '' ? $notes : null,
            ], 'physical_orders');

            if ($seen) {
                $this->insertRow([
                    'physical_order_id' => $orderId,
                    'patient_name'      => trim($rx['patient_name']),
                    'doctor_name'       => trim($rx['doctor_name']),
                    'prescription_date' => $rx['prescription_date'],
                ], 'counter_prescriptions');
            }

            // 2. Take the stock, earliest expiry first: one item row per batch.
            foreach ($plan as $step) {
                $taken = $stock->takeFefo($step['batches'], $step['item']['quantity'], $pharmacistId,
                    Status::REF_PHYSICAL_ORDER, $orderId, 'POS Counter Sale');

                foreach ($taken as $part) {
                    $this->insertRow([
                        'order_id'            => $orderId,
                        'medicine_id'         => (int) $step['medicine']['medicine_id'],
                        'batch_id'            => $part['batch_id'],
                        'quantity'            => $part['quantity'],
                        'prescribed_quantity' => $step['item']['prescribed_quantity'],
                        'frequency'           => $step['item']['frequency'],
                        'unit_price'          => (float) $step['medicine']['unit_price'],
                        'subtotal'            => $part['quantity'] * (float) $step['medicine']['unit_price'],
                    ], 'physical_order_items');
                }
            }

            $this->insertRow([
                'physical_order_id' => $orderId,
                'payment_method'    => $paymentMethod,
                // The pharmacist took the money at the counter, now. NOW() comes
                // from the database, so it uses the same clock as payment_date.
                'collected_by'      => $pharmacistId,
                'collected_at'      => $this->fetchValue('SELECT NOW()'),
                'amount'            => $total,
                'payment_status'    => Status::PAYMENT_SUCCESSFUL,
            ], 'payments');

            $db->commit();
            return $orderId;

        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $this->error = $e instanceof RuntimeException ? $e->getMessage() : 'The sale could not be saved.';
            error_log('PhysicalSale::createSale - ' . $e->getMessage());
            return null;
        }
    }

    public function cancelSale(int $orderId, int $userId, string $status, string $reason): bool
    {
        $db = $this->db();

        try {
            $db->beginTransaction();

            // Lock the sale and its payment: a second cancel (double click, or
            // another pharmacist) waits here, then sees Refunded and stops, so
            // the stock is never returned twice.
            $payment = $this->lockSalePayment($orderId);
            if ($payment === null) {
                throw new RuntimeException('That sale was not found.');
            }
            if ($payment['payment_status'] === Status::PAYMENT_REFUNDED) {
                throw new RuntimeException('That sale is already cancelled.');
            }

            $items = $this->fetchAll(
                "SELECT batch_id, quantity FROM physical_order_items WHERE order_id = :order_id FOR UPDATE",
                ['order_id' => $orderId]
            );

            foreach ($items as $item) {
                $this->returnStock((int) $item['batch_id'], (int) $item['quantity']);
                $this->logStockChange((int) $item['batch_id'], $userId, Status::CHANGE_RETURN, (int) $item['quantity'], $orderId, "Order $status: $reason");
            }

            $this->exec(
                "UPDATE physical_orders
                    SET notes = CONCAT(IFNULL(notes, ''), ' [', :status_label, ': ', :reason, ']')
                  WHERE order_id = :order_id",
                ['status_label' => $status, 'reason' => $reason, 'order_id' => $orderId]
            );

            $this->exec(
                "UPDATE payments SET payment_status = :refunded_status WHERE physical_order_id = :order_id",
                ['refunded_status' => Status::PAYMENT_REFUNDED, 'order_id' => $orderId]
            );

            $db->commit();
            return true;

        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $this->error = $e instanceof RuntimeException ? $e->getMessage() : 'The sale could not be cancelled.';
            error_log('PhysicalSale::cancelSale - ' . $e->getMessage());
            return false;
        }
    }

    public function updateQuantities(int $orderId, array $quantities, int $userId): bool
    {
        $db = $this->db();

        try {
            $db->beginTransaction();

            // Same lock as cancelSale(): two edits (or an edit and a cancel)
            // run one after the other, each from the quantities saved by the last.
            $payment = $this->lockSalePayment($orderId);
            if ($payment === null) {
                throw new RuntimeException('That sale was not found.');
            }
            if ($payment['payment_status'] === Status::PAYMENT_REFUNDED) {
                throw new RuntimeException('A cancelled sale cannot be edited.');
            }

            foreach ($quantities as $itemId => $newQty) {
                $item = $this->fetchOne(
                    "SELECT item_id, batch_id, quantity, unit_price
                       FROM physical_order_items
                      WHERE item_id = :item_id AND order_id = :order_id
                        FOR UPDATE",
                    ['item_id' => $itemId, 'order_id' => $orderId]
                );
                if ($item === null) {
                    throw new RuntimeException('One of the items does not belong to this sale.');
                }

                $delta = $newQty - (int) $item['quantity'];
                if ($delta === 0) {
                    continue;
                }

                if ($delta > 0) {
                    if (!$this->batchIsSellable((int) $item['batch_id'])) {
                        throw new RuntimeException('This batch can no longer be sold, so its quantity cannot go up. Make a new sale instead.');
                    }
                    if (!$this->takeStock((int) $item['batch_id'], $delta)) {
                        throw new RuntimeException('Not enough stock left in that batch for the new quantity.');
                    }
                } else {
                    $this->returnStock((int) $item['batch_id'], -$delta);
                }

                $this->logStockChange((int) $item['batch_id'], $userId, Status::CHANGE_ADJUSTMENT, -$delta, $orderId, 'POS Delta Quantity Adjustment');

                $this->exec(
                    "UPDATE physical_order_items SET quantity = :qty, subtotal = :subtotal WHERE item_id = :item_id",
                    ['qty' => $newQty, 'subtotal' => $newQty * (float) $item['unit_price'], 'item_id' => $itemId]
                );
            }

            $newTotal = (float) $this->fetchValue(
                "SELECT SUM(subtotal) FROM physical_order_items WHERE order_id = :order_id",
                ['order_id' => $orderId]
            );

            $this->exec("UPDATE physical_orders SET total_amount = :total WHERE order_id = :order_id",
                ['total' => $newTotal, 'order_id' => $orderId]);
            $this->exec("UPDATE payments SET amount = :total WHERE physical_order_id = :order_id",
                ['total' => $newTotal, 'order_id' => $orderId]);

            $db->commit();
            return true;

        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $this->error = $e instanceof RuntimeException ? $e->getMessage() : 'The quantities could not be saved.';
            error_log('PhysicalSale::updateQuantities - ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Add the customer fields every sale screen prints (NIC change, D11):
     *   customer_label       the record's name, or "Walk-in Customer" (also for
     *                        old sales with no customer_id)
     *   customer_nic_masked  ********1234, or null for Walk-in
     *   customer_given_name  the optional typed name, when it adds something
     */
    private static function withCustomerLabel(array $row): array
    {
        $isWalkIn = $row['customer_record_name'] === null || (int) $row['customer_is_walk_in'] === 1;

        $row['customer_label']      = $isWalkIn ? self::WALK_IN_LABEL : $row['customer_record_name'];
        $row['customer_nic_masked'] = (!$isWalkIn && $row['customer_nic'] !== null) ? Nic::mask($row['customer_nic']) : null;

        $typed = trim((string) $row['customer_name']);
        $row['customer_given_name'] = ($typed !== '' && $typed !== $row['customer_label'] && $typed !== self::WALK_IN_LABEL)
            ? $typed : null;

        return $row;
    }

    /**
     * True if this batch passes the shared sellable rule. The row is locked,
     * so it cannot change between this check and taking the stock.
     */
    private function batchIsSellable(int $batchId): bool
    {
        return $this->fetchValue(
            'SELECT b.batch_id FROM stock_batches b
              WHERE b.batch_id = :id AND ' . InventoryBatch::sellableSql() . ' FOR UPDATE',
            ['id' => $batchId]
        ) !== null;
    }

    private function takeStock(int $batchId, int $qty): bool
    {
        $done = $this->exec(
            "UPDATE stock_batches SET quantity = quantity - :qty
              WHERE batch_id = :batch_id AND quantity >= :min_qty",
            ['qty' => $qty, 'min_qty' => $qty, 'batch_id' => $batchId]
        );

        $this->exec(
            "UPDATE stock_batches SET status = :depleted WHERE batch_id = :batch_id AND quantity = 0",
            ['depleted' => Status::BATCH_DEPLETED, 'batch_id' => $batchId]
        );

        return $done > 0;
    }

    /** Lock the sale row, then its payment row, and return the payment (or null). */
    private function lockSalePayment(int $orderId): ?array
    {
        $sale = $this->fetchOne(
            'SELECT order_id FROM physical_orders WHERE order_id = :order_id FOR UPDATE',
            ['order_id' => $orderId]
        );
        if ($sale === null) {
            return null;
        }
        return $this->fetchOne(
            'SELECT payment_id, payment_status FROM payments WHERE physical_order_id = :order_id FOR UPDATE',
            ['order_id' => $orderId]
        );
    }

    private function returnStock(int $batchId, int $qty): void
    {
        $this->exec(
            "UPDATE stock_batches
                SET quantity = quantity + :qty,
                    status = IF(expiry_date < CURDATE(), :expired, :available)
              WHERE batch_id = :batch_id",
            [
                'qty'       => $qty,
                'expired'   => Status::BATCH_EXPIRED,
                'available' => Status::BATCH_AVAILABLE,
                'batch_id'  => $batchId,
            ]
        );
    }

    private function logStockChange(int $batchId, int $userId, string $type, int $qty, int $orderId, string $notes): void
    {
        $this->insertRow([
            'batch_id'       => $batchId,
            'user_id'        => $userId,
            'change_type'    => $type,
            'quantity'       => $qty,
            'reference_id'   => $orderId,
            'reference_type' => Status::REF_PHYSICAL_ORDER,
            'notes'          => $notes,
        ], 'stock_changes');
    }
}