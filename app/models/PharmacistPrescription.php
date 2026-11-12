<?php
/**
 * PharmacistPrescription - the Pharmacist's side of prescriptions.
 * Owner: Pharmacist module.
 *
 * Tables: prescriptions, prescription_items, medicines, stock_batches
 * (sellable stock), drug_interactions, family_members,
 * family_member_health_flags, users, online_orders, payments,
 * notifications (through the shared Notification model).
 *
 * The life of a prescription (SPEC 3, decisions 18 and 19):
 *   Pending -> the pharmacist lists the medicines (prescription_items),
 *   picks a substitute for anything out of stock, checks interactions ->
 *   Approved (valid for the prescription_valid_hours setting) or Rejected
 *   (a reason is required). Only a Pending prescription can be changed.
 *
 * How prescription_items stores a line:
 *   medicine_id             what the doctor prescribed
 *   prescribed_quantity     how many packs
 *   prescribed_dosage       e.g. "1 tablet twice a day"
 *   instructions            optional extra text
 *   substitute_medicine_id  the in-stock equivalent the pharmacist chose
 *   substitute_decision     'Approved' when the pharmacist chose it
 *   fulfillment_status      Pending / Available / Substitute_approved /
 *                           Awaiting_restock
 */
class PharmacistPrescription extends Model
{
    protected string $table = 'prescriptions';

    /** Rows per page on the queue. */
    public const PER_PAGE = 10;

    /** Most packs on one line, and the longest texts we keep. */
    public const MAX_QUANTITY   = 1000;
    public const DOSAGE_MAX     = 100;    // prescription_items.prescribed_dosage VARCHAR(100)
    public const NOTES_MAX      = 1000;

    /* ==================================================================
     * Queue
     * ================================================================== */

    /** WHERE for the queue: optional status, optional name search. */
    private function queueWhere(array $filters): array
    {
        $where  = [];
        $params = [];

        if (($filters['status'] ?? '') !== '') {
            $where[] = 'p.status = :status';
            $params['status'] = $filters['status'];
        }
        if (($filters['q'] ?? '') !== '') {
            // Customer name OR family member name.
            $where[] = '(u.full_name LIKE :q1 OR fm.name LIKE :q2)';
            $params['q1'] = '%' . $filters['q'] . '%';
            $params['q2'] = '%' . $filters['q'] . '%';
        }

        return [$where ? ' WHERE ' . implode(' AND ', $where) : '', $params];
    }

    /**
     * One page of the queue. Pending first (oldest first, so nobody waits
     * longest), then the decided ones, newest first.
     */
    public function queue(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->queueWhere($filters);
        $params['pending']  = Status::RX_PENDING;
        $params['pending2'] = Status::RX_PENDING;

        return $this->fetchAll(
            'SELECT p.prescription_id, p.status, p.uploaded_at, p.valid_until,
                    u.full_name AS customer_name, u.nic AS customer_nic, fm.name AS member_name,
                    fm.relationship AS member_relationship
               FROM prescriptions p
               JOIN users u ON u.user_id = p.customer_id
          LEFT JOIN family_members fm ON fm.id = p.family_member_id'
            . $where . '
              ORDER BY (p.status = :pending) DESC,
                       CASE WHEN p.status = :pending2 THEN p.uploaded_at END ASC,
                       p.uploaded_at DESC
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }

    public function queueCount(array $filters): int
    {
        [$where, $params] = $this->queueWhere($filters);

        return (int) $this->fetchValue(
            'SELECT COUNT(*)
               FROM prescriptions p
               JOIN users u ON u.user_id = p.customer_id
          LEFT JOIN family_members fm ON fm.id = p.family_member_id' . $where,
            $params
        );
    }

    /**
     * Every prescription for the history screen. total_amount and
     * payment_method come from the online order made from the prescription;
     * they are NULL when no order exists yet.
     */
    public function getAllForHistory(): array
    {
        return $this->fetchAll(
            "SELECT p.prescription_id,
                    p.status,
                    p.uploaded_at AS order_date,
                    COALESCE(fm.name, u.full_name) AS patient_name,
                    oo.total_amount,
                    pay.payment_method
               FROM prescriptions p
               JOIN users u ON u.user_id = p.customer_id
               LEFT JOIN family_members fm ON fm.id = p.family_member_id
               LEFT JOIN online_orders oo ON oo.prescription_id = p.prescription_id
               LEFT JOIN payments pay ON pay.online_order_id = oo.order_id
              ORDER BY p.prescription_id DESC"
        );
    }

    /* ==================================================================
     * One prescription (review screen)
     * ================================================================== */

    /** The prescription with the customer and the family member, or null. */
    public function find(int $id): ?array
    {
        return $this->fetchOne(
            'SELECT p.*, u.full_name AS customer_name, u.nic AS customer_nic, u.phone AS customer_phone,
                    u.email AS customer_email, fm.name AS member_name,
                    fm.relationship AS member_relationship, fm.date_of_birth AS member_dob,
                    reviewer.full_name AS pharmacist_name
               FROM prescriptions p
               JOIN users u          ON u.user_id = p.customer_id
          LEFT JOIN family_members fm ON fm.id = p.family_member_id
          LEFT JOIN users reviewer   ON reviewer.user_id = p.pharmacist_id
              WHERE p.prescription_id = :id',
            ['id' => $id]
        );
    }

    /**
     * The patient's allergies and conditions (family_member_health_flags).
     * The patient is the family member, or - when family_member_id is NULL
     * - the customer's own 'Self' row.
     */
    public function healthFlags(array $prescription): array
    {
        if ($prescription['family_member_id'] !== null) {
            return $this->fetchAll(
                'SELECT type, value FROM family_member_health_flags
                  WHERE member_id = :member ORDER BY type, value',
                ['member' => (int) $prescription['family_member_id']]
            );
        }

        return $this->fetchAll(
            'SELECT f.type, f.value
               FROM family_member_health_flags f
               JOIN family_members m ON m.id = f.member_id
              WHERE m.user_id = :customer AND m.relationship = :self
              ORDER BY f.type, f.value',
            ['customer' => (int) $prescription['customer_id'], 'self' => Status::RELATIONSHIP_SELF]
        );
    }

    /** "Kamal Wijesinghe (Father of Nadeesha Perera)" or the customer's name. */
    public static function patientLabel(array $prescription): string
    {
        if ($prescription['member_name'] === null
            || $prescription['member_relationship'] === Status::RELATIONSHIP_SELF) {
            return $prescription['customer_name'];
        }
        return $prescription['member_name'] . ' (' . $prescription['member_relationship']
             . ' of ' . $prescription['customer_name'] . ')';
    }

    /**
     * The medicines on the prescription, each with live sellable stock of
     * the medicine and of its substitute.
     */
    public function items(int $prescriptionId): array
    {
        return $this->fetchAll(
            'SELECT pi.*, m.name AS medicine_name, m.generic_name, m.status AS medicine_status,
                    ' . InventoryBatch::medicineStockSql() . ' AS stock,
                    s.name AS substitute_name,
                    (SELECT COALESCE(SUM(b.quantity), 0) FROM stock_batches b
                      WHERE b.medicine_id = s.medicine_id AND ' . InventoryBatch::sellableSql() . ') AS substitute_stock
               FROM prescription_items pi
               JOIN medicines m      ON m.medicine_id = pi.medicine_id
          LEFT JOIN medicines s      ON s.medicine_id = pi.substitute_medicine_id
              WHERE pi.prescription_id = :id
              ORDER BY pi.prescription_item_id',
            ['id' => $prescriptionId]
        );
    }

    /** One item of one prescription, or null. */
    public function findItem(int $prescriptionId, int $itemId): ?array
    {
        foreach ($this->items($prescriptionId) as $item) {
            if ((int) $item['prescription_item_id'] === $itemId) {
                return $item;
            }
        }
        return null;
    }

    /* ==================================================================
     * Changing the items (only while Pending)
     * ================================================================== */

    /** Throws if the prescription is not Pending any more. */
    private function requirePending(int $prescriptionId): void
    {
        $status = $this->fetchValue(
            'SELECT status FROM prescriptions WHERE prescription_id = :id',
            ['id' => $prescriptionId]
        );
        if ($status !== Status::RX_PENDING) {
            throw new RuntimeException('This prescription is already ' . ($status ?? 'gone') . ' and cannot be changed.');
        }
    }

    /**
     * Add a prescribed medicine. Status: Available if there is enough
     * sellable stock now, otherwise Pending (the pharmacist may pick a
     * substitute; at approval it becomes Awaiting_restock).
     */
    public function addItem(int $prescriptionId, int $medicineId, int $quantity, string $dosage, string $instructions): void
    {
        $this->requirePending($prescriptionId);

        $medicine = $this->fetchOne(
            'SELECT m.medicine_id, m.name, ' . InventoryBatch::medicineStockSql() . ' AS stock
               FROM medicines m WHERE m.medicine_id = :id AND m.status = :active',
            ['id' => $medicineId, 'active' => Status::MEDICINE_ACTIVE]
        );
        if ($medicine === null) {
            throw new RuntimeException('That medicine is not available (it must be Active).');
        }

        $already = $this->fetchValue(
            'SELECT 1 FROM prescription_items WHERE prescription_id = :p AND medicine_id = :m',
            ['p' => $prescriptionId, 'm' => $medicineId]
        );
        if ($already !== null) {
            throw new RuntimeException($medicine['name'] . ' is already on this prescription. Remove it first to change it.');
        }

        $this->insertRow([
            'prescription_id'     => $prescriptionId,
            'medicine_id'         => $medicineId,
            'prescribed_quantity' => $quantity,
            'prescribed_dosage'   => $dosage === '' ? null : $dosage,
            'instructions'        => $instructions === '' ? null : $instructions,
            'fulfillment_status'  => (int) $medicine['stock'] >= $quantity
                                        ? Status::RX_ITEM_AVAILABLE
                                        : Status::RX_ITEM_PENDING,
        ], 'prescription_items');
    }

    /** Remove one line. Returns the medicine name for the message. */
    public function removeItem(int $prescriptionId, int $itemId): string
    {
        $this->requirePending($prescriptionId);

        $item = $this->findItem($prescriptionId, $itemId);
        if ($item === null) {
            throw new RuntimeException('That item is not on this prescription.');
        }

        $this->exec(
            'DELETE FROM prescription_items WHERE prescription_item_id = :item AND prescription_id = :p',
            ['item' => $itemId, 'p' => $prescriptionId]
        );
        return $item['medicine_name'];
    }

    /**
     * Possible substitutes for an item: Active medicines with the SAME
     * generic name, in stock, other than the prescribed one.
     */
    public function substituteOptions(array $item): array
    {
        if ($item['generic_name'] === null || $item['generic_name'] === '') {
            return [];
        }

        return $this->fetchAll(
            'SELECT m.medicine_id, m.name, m.generic_name, m.unit_price, m.requires_prescription,
                    ' . InventoryBatch::medicineStockSql() . ' AS stock
               FROM medicines m
              WHERE m.status = :active
                AND m.generic_name = :generic
                AND m.medicine_id <> :id
                AND ' . InventoryBatch::medicineStockSql() . ' > 0
              ORDER BY m.name',
            [
                'active'  => Status::MEDICINE_ACTIVE,
                'generic' => $item['generic_name'],
                'id'      => (int) $item['medicine_id'],
            ]
        );
    }

    /**
     * The pharmacist picks a substitute (decision 18: no customer approval).
     * It must be one of substituteOptions(). Returns its name.
     */
    public function setSubstitute(int $prescriptionId, int $itemId, int $substituteId): string
    {
        $this->requirePending($prescriptionId);

        $item = $this->findItem($prescriptionId, $itemId);
        if ($item === null) {
            throw new RuntimeException('That item is not on this prescription.');
        }

        $chosen = null;
        foreach ($this->substituteOptions($item) as $option) {
            if ((int) $option['medicine_id'] === $substituteId) {
                $chosen = $option;
            }
        }
        if ($chosen === null) {
            throw new RuntimeException('Choose an in-stock medicine with the same generic name.');
        }

        $this->exec(
            'UPDATE prescription_items
                SET substitute_medicine_id = :sub, substitute_decision = :approved,
                    fulfillment_status = :status
              WHERE prescription_item_id = :item',
            [
                'sub'      => $substituteId,
                'approved' => Status::SUBSTITUTE_APPROVED,
                'status'   => Status::RX_ITEM_SUBSTITUTE_APPROVED,
                'item'     => $itemId,
            ]
        );
        return $chosen['name'];
    }

    /** Undo a substitute: back to the prescribed medicine. */
    public function clearSubstitute(int $prescriptionId, int $itemId): void
    {
        $this->requirePending($prescriptionId);

        $item = $this->findItem($prescriptionId, $itemId);
        if ($item === null) {
            throw new RuntimeException('That item is not on this prescription.');
        }

        $this->exec(
            'UPDATE prescription_items
                SET substitute_medicine_id = NULL, substitute_decision = NULL, fulfillment_status = :status
              WHERE prescription_item_id = :item',
            [
                'status' => (int) $item['stock'] >= (int) $item['prescribed_quantity']
                                ? Status::RX_ITEM_AVAILABLE : Status::RX_ITEM_PENDING,
                'item'   => $itemId,
            ]
        );
    }

    /* ==================================================================
     * Drug interactions
     * ================================================================== */

    /**
     * Every interacting pair among the medicines that will really be
     * given: the substitute if one was chosen, otherwise the prescribed
     * medicine. drug_interactions stores each pair once (smaller id first),
     * so looking for both ids in the list finds it either way.
     */
    public function interactions(int $prescriptionId): array
    {
        $ids = [];
        foreach ($this->items($prescriptionId) as $item) {
            $ids[] = (int) ($item['substitute_medicine_id'] ?? $item['medicine_id']);
        }
        return $this->interactionsAmong($ids);
    }

    /**
     * Every drug_interactions row where BOTH medicines are in $medicineIds.
     * Also used for the medicines of an online order (PharmacistOrder).
     */
    public function interactionsAmong(array $medicineIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $medicineIds)));
        if (count($ids) < 2) {
            return [];
        }

        // One placeholder per id, twice (real prepared statements need unique names).
        $first = [];
        $second = [];
        $params = [];
        foreach ($ids as $i => $id) {
            $first[]  = ':a' . $i;
            $second[] = ':b' . $i;
            $params['a' . $i] = $id;
            $params['b' . $i] = $id;
        }

        return $this->fetchAll(
            'SELECT d.severity, d.description, m1.name AS medicine1, m2.name AS medicine2
               FROM drug_interactions d
               JOIN medicines m1 ON m1.medicine_id = d.medicine1_id
               JOIN medicines m2 ON m2.medicine_id = d.medicine2_id
              WHERE d.medicine1_id IN (' . implode(', ', $first) . ')
                AND d.medicine2_id IN (' . implode(', ', $second) . ')
              ORDER BY FIELD(d.severity, :critical, :high, :moderate, :low)',
            $params + [
                'critical' => Status::SEVERITY_CRITICAL,
                'high'     => Status::SEVERITY_HIGH,
                'moderate' => Status::SEVERITY_MODERATE,
                'low'      => Status::SEVERITY_LOW,
            ]
        );
    }

    /* ==================================================================
     * Decision: approve or reject (one transaction each)
     * ================================================================== */

    /**
     * Approve a Pending prescription, in ONE transaction:
     *   - at least one item
     *   - an interaction needs a written override (saved in the notes)
     *   - each item's final status from live stock:
     *       substitute chosen -> Substitute_approved
     *       enough stock      -> Available
     *       otherwise         -> Awaiting_restock (approval still allowed)
     *   - status Approved, pharmacist_id, reviewed_at, approved_at,
     *     valid_until = now + $validHours, pharmacist_notes
     *   - a notification to the customer
     * Throws RuntimeException with a message for the pharmacist.
     * Returns the valid_until value.
     */
    public function approve(int $prescriptionId, int $pharmacistId, string $notes, string $override, int $validHours): string
    {
        $db = $this->db();
        $db->beginTransaction();
        try {
            $prescription = $this->fetchOne(
                'SELECT prescription_id, customer_id, status FROM prescriptions
                  WHERE prescription_id = :id FOR UPDATE',
                ['id' => $prescriptionId]
            );
            if ($prescription === null || $prescription['status'] !== Status::RX_PENDING) {
                throw new RuntimeException('Only a Pending prescription can be approved.');
            }

            $items = $this->items($prescriptionId);
            if (empty($items)) {
                throw new RuntimeException('Add at least one prescribed medicine before approving.');
            }

            // Interactions never block on their own, but need a written reason.
            if ($this->interactions($prescriptionId) && $override === '') {
                throw new RuntimeException('There is a drug interaction. Remove or substitute an item, or write an override justification.');
            }
            if ($override !== '') {
                $notes = trim($notes . "\nInteraction override: " . $override);
            }

            // Final status of every line, from stock right now.
            $substituted = [];
            $waiting     = [];
            foreach ($items as $item) {
                if ($item['substitute_medicine_id'] !== null) {
                    $status = Status::RX_ITEM_SUBSTITUTE_APPROVED;
                    $substituted[] = $item['substitute_name'] . ' instead of ' . $item['medicine_name'];
                } elseif ((int) $item['stock'] >= (int) $item['prescribed_quantity']) {
                    $status = Status::RX_ITEM_AVAILABLE;
                } else {
                    $status = Status::RX_ITEM_AWAITING_RESTOCK;
                    $waiting[] = $item['medicine_name'];
                }
                $this->exec(
                    'UPDATE prescription_items SET fulfillment_status = :status WHERE prescription_item_id = :item',
                    ['status' => $status, 'item' => (int) $item['prescription_item_id']]
                );
            }

            $this->exec(
                'UPDATE prescriptions
                    SET status = :approved, pharmacist_id = :pharmacist, pharmacist_notes = :notes,
                        reviewed_at = NOW(), approved_at = NOW(),
                        valid_until = NOW() + INTERVAL ' . max(1, $validHours) . ' HOUR
                  WHERE prescription_id = :id',
                [
                    'approved'   => Status::RX_APPROVED,
                    'pharmacist' => $pharmacistId,
                    'notes'      => $notes === '' ? null : $notes,
                    'id'         => $prescriptionId,
                ]
            );

            $validUntil = (string) $this->fetchValue(
                'SELECT valid_until FROM prescriptions WHERE prescription_id = :id',
                ['id' => $prescriptionId]
            );

            // Tell the customer, including any substitution.
            $message = 'You can order the medicines on it until ' . dt($validUntil) . '.';
            if ($substituted) {
                $message .= ' The pharmacist substituted: ' . implode('; ', $substituted) . '.';
            }
            if ($waiting) {
                $message .= ' Waiting for new stock: ' . implode(', ', $waiting) . '.';
            }
            (new Notification())->sendToCustomer(
                (int) $prescription['customer_id'],
                'notify_prescriptions',
                'Prescription #' . $prescriptionId . ' approved, valid until ' . dt($validUntil),
                $message,
                null,
                '/customer/prescription/status/' . $prescriptionId   // link to the customer's page
            );

            $db->commit();
            return $validUntil;
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /** Reject a Pending prescription with a reason (one transaction). */
    public function reject(int $prescriptionId, int $pharmacistId, string $reason): void
    {
        $db = $this->db();
        $db->beginTransaction();
        try {
            $prescription = $this->fetchOne(
                'SELECT prescription_id, customer_id, status FROM prescriptions
                  WHERE prescription_id = :id FOR UPDATE',
                ['id' => $prescriptionId]
            );
            if ($prescription === null || $prescription['status'] !== Status::RX_PENDING) {
                throw new RuntimeException('Only a Pending prescription can be rejected.');
            }

            $this->exec(
                'UPDATE prescriptions
                    SET status = :rejected, pharmacist_id = :pharmacist, pharmacist_notes = :reason,
                        reviewed_at = NOW()
                  WHERE prescription_id = :id',
                [
                    'rejected'   => Status::RX_REJECTED,
                    'pharmacist' => $pharmacistId,
                    'reason'     => $reason,
                    'id'         => $prescriptionId,
                ]
            );

            (new Notification())->sendToCustomer(
                (int) $prescription['customer_id'],
                'notify_prescriptions',
                'Prescription #' . $prescriptionId . ' was not approved',
                'Reason: ' . $reason,
                null,
                '/customer/prescription/status/' . $prescriptionId   // link to the customer's page
            );

            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }
}
