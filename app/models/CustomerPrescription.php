<?php
/**
 * CustomerPrescription - the customer's own prescriptions.
 * Owner: Customer module. (The Pharmacist reviews them through
 * PharmacistPrescription.)
 *
 * Tables: prescriptions, prescription_items (read only here),
 *         family_members (who the prescription is for), online_orders
 *         (to see if a prescription is already used), medicines and
 *         stock_batches (price and sellable stock, read only).
 *
 * SECURITY RULE: every method takes the logged-in customer's id and puts
 * "customer_id = :customer" in the WHERE clause. An id from the URL or a
 * form is never enough on its own to read someone else's prescription.
 *
 * Who it is for: family_member_id. NULL means the account holder
 * (docs/SCHEMA.md). Older demo rows point at the account holder's own
 * 'Self' family_members row instead, so both are treated as "yourself".
 */
class CustomerPrescription extends Model
{
    protected string $table = 'prescriptions';

    /** Prescriptions per page on the history list. */
    public const PER_PAGE = 10;

    /**
     * Session key: the prescription whose "Order these medicines" button
     * was used last, so checkout can pre-select it.
     */
    public const CHECKOUT_SESSION_KEY = 'checkout_prescription_id';

    /** How one prescription medicine in the cart compares with a prescription. */
    public const COVER_OK        = 'covered';     // on it, quantity within the limit
    public const COVER_MISSING   = 'missing';     // not on it
    public const COVER_TOO_MANY  = 'too_many';    // on it, but more packs than prescribed

    /** Words the customer sees for each status. */
    public const LABELS = [
        Status::RX_PENDING  => 'Waiting for review',
        Status::RX_APPROVED => 'Approved',
        Status::RX_PREPARED => 'Prepared by pharmacist',
        Status::RX_REJECTED => 'Rejected',
    ];

    /** Colour group per status (CSS classes ps-status-<tone> in style.css). */
    private const TONES = [
        Status::RX_PENDING  => 'pending',
        Status::RX_APPROVED => 'approved',
        Status::RX_PREPARED => 'processing',
        Status::RX_REJECTED => 'rejected',
    ];

    /** The columns every screen needs, with who it is for. */
    private const SELECT_SQL = 'SELECT p.prescription_id, p.customer_id, p.family_member_id,
                                       p.image_path, p.customer_notes, p.pharmacist_notes,
                                       p.status, p.uploaded_at, p.reviewed_at, p.approved_at,
                                       p.valid_until, fm.name AS member_name,
                                       fm.relationship AS member_relationship
                                  FROM prescriptions p
                             LEFT JOIN family_members fm ON fm.id = p.family_member_id';

    /* ==================================================================
     * Reading (always scoped to the customer)
     * ================================================================== */

    public function expiringSoon(int $customerId): array
    {
        return $this->fetchAll(self::SELECT_SQL . ' WHERE p.customer_id = :customer AND p.status = :approved
            AND p.valid_until > :now AND p.valid_until <= :cutoff ORDER BY p.valid_until',
            ['customer' => $customerId, 'approved' => Status::RX_APPROVED, 'now' => date('Y-m-d H:i:s'),
             'cutoff' => date('Y-m-d H:i:s', time() + 72 * 3600)]);
    }

    /** One page of the customer's prescriptions, newest first. */
    public function listForCustomer(int $customerId, int $limit, int $offset): array
    {
        return $this->fetchAll(
            self::SELECT_SQL . '
              WHERE p.customer_id = :customer
              ORDER BY p.uploaded_at DESC, p.prescription_id DESC
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            ['customer' => $customerId]
        );
    }

    public function countForCustomer(int $customerId): int
    {
        return (int) $this->fetchValue(
            'SELECT COUNT(*) FROM prescriptions WHERE customer_id = :customer',
            ['customer' => $customerId]
        );
    }

    /** One prescription, or null if it does not exist OR is not this customer's. */
    public function find(int $customerId, int $prescriptionId): ?array
    {
        return $this->fetchOne(
            self::SELECT_SQL . ' WHERE p.prescription_id = :id AND p.customer_id = :customer',
            ['id' => $prescriptionId, 'customer' => $customerId]
        );
    }

    /**
     * The medicines the pharmacist read off it (empty until reviewed).
     * "name" is the prescribed medicine. The price, status and sellable
     * stock are of the medicine the customer would actually buy: the
     * pharmacist's substitute if there is one, otherwise the prescribed
     * one (alias m, so the shared stock rule can be used).
     */
    public function items(int $customerId, int $prescriptionId): array
    {
        return $this->fetchAll(
            'SELECT pi.prescribed_quantity, pi.prescribed_dosage, pi.instructions, pi.fulfillment_status,
                    pi.medicine_id, pi.substitute_medicine_id,
                    pm.name, s.name AS substitute_name,
                    m.unit_price, m.reorder_level, m.status AS medicine_status,
                    ' . InventoryBatch::medicineStockSql() . ' AS stock
               FROM prescription_items pi
               JOIN prescriptions p ON p.prescription_id = pi.prescription_id
               JOIN medicines pm    ON pm.medicine_id = pi.medicine_id
          LEFT JOIN medicines s     ON s.medicine_id = pi.substitute_medicine_id
               JOIN medicines m     ON m.medicine_id = COALESCE(pi.substitute_medicine_id, pi.medicine_id)
              WHERE pi.prescription_id = :id AND p.customer_id = :customer
              ORDER BY pm.name',
            ['id' => $prescriptionId, 'customer' => $customerId]
        );
    }

    /**
     * The order (reference) that already uses this prescription and is
     * still alive (not Cancelled or Rejected), or null if there is none.
     */
    public function liveOrderReference(int $prescriptionId): ?string
    {
        $reference = $this->fetchValue(
            'SELECT order_reference FROM online_orders
              WHERE prescription_id = :id AND status NOT IN (:cancelled, :rejected)
              LIMIT 1',
            [
                'id'        => $prescriptionId,
                'cancelled' => Status::ORDER_CANCELLED,
                'rejected'  => Status::ORDER_REJECTED,
            ]
        );
        return $reference === null ? null : (string) $reference;
    }

    /**
     * Why this prescription cannot be used for an order right now, or null
     * if it can. One clear sentence per case, shown to the customer.
     * (Who it is for is checked separately, at checkout.)
     */
    public function orderProblem(array $prescription): ?string
    {
        $name = 'Prescription #' . (int) $prescription['prescription_id'];

        if ($prescription['status'] === Status::RX_PENDING) {
            return $name . ' is still waiting for a pharmacist to review it. You can order once it is approved.';
        }
        if ($prescription['status'] === Status::RX_REJECTED) {
            return $name . ' was rejected, so it cannot be used for an order.';
        }
        if ($prescription['status'] === Status::RX_PREPARED) {
            return $name . ' has already been used for an order that was prepared.';
        }
        if (self::isExpired($prescription)) {
            return $name . ' expired on ' . dt($prescription['valid_until']) . '. Please upload the prescription again.';
        }

        $reference = $this->liveOrderReference((int) $prescription['prescription_id']);
        if ($reference !== null) {
            return $name . ' is already used by order ' . $reference . '. One prescription can be used for one order.';
        }
        return null;
    }

    /**
     * The message for place() when the chosen prescription is not usable
     * for this order. Finds the exact reason; the general sentence is only
     * a last fallback (for example if something changed a moment ago).
     * $memberId NULL = the order is for the account holder.
     */
    public function refusalReason(int $customerId, int $prescriptionId, ?int $memberId): string
    {
        if ($prescriptionId < 1) {
            return 'Please choose a prescription for the prescription medicines in your cart.';
        }

        $prescription = $this->find($customerId, $prescriptionId);
        if ($prescription === null) {
            return 'That prescription was not found in your account.';
        }

        $problem = $this->orderProblem($prescription);
        if ($problem !== null) {
            return $problem;
        }

        if (self::personKey($prescription) !== $memberId) {
            if (self::personKey($prescription) === null) {
                return 'Prescription #' . $prescriptionId . ' is for you, not for the family member this order is for.';
            }
            return 'Prescription #' . $prescriptionId . ' is for ' . self::whoFor($prescription)
                . ', not for the person this order is for.';
        }

        return 'Please choose an approved, still valid prescription for the same person. It cannot be one that another order already uses.';
    }

    /** Orders that used this prescription (reference, status). */
    public function ordersUsing(int $customerId, int $prescriptionId): array
    {
        return $this->fetchAll(
            'SELECT order_id, order_reference, status, created_at
               FROM online_orders
              WHERE prescription_id = :id AND customer_id = :customer
              ORDER BY created_at DESC',
            ['id' => $prescriptionId, 'customer' => $customerId]
        );
    }

    /** The newest few, for the dashboard. */
    public function recent(int $customerId, int $limit = 3): array
    {
        return $this->listForCustomer($customerId, $limit, 0);
    }

    /** How many are still waiting for the pharmacist. */
    public function countPending(int $customerId): int
    {
        return (int) $this->fetchValue(
            'SELECT COUNT(*) FROM prescriptions WHERE customer_id = :customer AND status = :pending',
            ['customer' => $customerId, 'pending' => Status::RX_PENDING]
        );
    }

    /* ==================================================================
     * Prescriptions that can be used for an order (checkout)
     * ================================================================== */

    /**
     * The SQL rule for "usable": Approved, still valid, and not used by
     * another order that is still alive (not Cancelled or Rejected).
     * A cancelled or rejected order frees its prescription again.
     */
    private const USABLE_SQL = 'p.status = :approved
                                AND p.valid_until > NOW()
                                AND NOT EXISTS (SELECT 1 FROM online_orders o
                                                 WHERE o.prescription_id = p.prescription_id
                                                   AND o.status NOT IN (:cancelled, :rejected))';

    private function usableParams(): array
    {
        return [
            'approved'  => Status::RX_APPROVED,
            'cancelled' => Status::ORDER_CANCELLED,
            'rejected'  => Status::ORDER_REJECTED,
        ];
    }

    /** Every usable prescription of the customer (any person), soonest to expire first. */
    public function usableForCustomer(int $customerId): array
    {
        return $this->fetchAll(
            self::SELECT_SQL . '
              WHERE p.customer_id = :customer AND ' . self::USABLE_SQL . '
              ORDER BY p.valid_until',
            ['customer' => $customerId] + $this->usableParams()
        );
    }

    /** The usable prescriptions of ONE person ($memberId NULL = the account holder). */
    public function usableForPerson(int $customerId, ?int $memberId): array
    {
        $list = [];
        foreach ($this->usableForCustomer($customerId) as $prescription) {
            if (self::personKey($prescription) === $memberId) {
                $list[] = $prescription;
            }
        }
        return $list;
    }

    /**
     * The chosen prescription, but only if it is usable AND for the same
     * person as the order ($memberId NULL = the account holder).
     * FOR UPDATE locks the row until the order's transaction ends, so two
     * orders placed at the same moment cannot both use it.
     */
    public function findUsableForOrder(int $customerId, int $prescriptionId, ?int $memberId): ?array
    {
        $row = $this->fetchOne(
            self::SELECT_SQL . '
              WHERE p.prescription_id = :id AND p.customer_id = :customer AND ' . self::USABLE_SQL . '
              FOR UPDATE',
            ['id' => $prescriptionId, 'customer' => $customerId] + $this->usableParams()
        );

        if ($row === null || self::personKey($row) !== $memberId) {
            return null;
        }
        return $row;
    }

    /**
     * What a prescription lets the customer buy: [medicine_id => packs].
     * Each prescription_items line allows its prescribed medicine and, if
     * the pharmacist chose one, its substitute, each up to
     * prescribed_quantity. (Only the customer's own prescription.)
     */
    public function allowedQuantities(int $customerId, int $prescriptionId): array
    {
        $rows = $this->fetchAll(
            'SELECT pi.medicine_id, pi.substitute_medicine_id, pi.prescribed_quantity
               FROM prescription_items pi
               JOIN prescriptions p ON p.prescription_id = pi.prescription_id
              WHERE pi.prescription_id = :id AND p.customer_id = :customer',
            ['id' => $prescriptionId, 'customer' => $customerId]
        );

        $allowed = [];
        foreach ($rows as $row) {
            $qty = (int) $row['prescribed_quantity'];
            $allowed[(int) $row['medicine_id']] = ($allowed[(int) $row['medicine_id']] ?? 0) + $qty;
            if ($row['substitute_medicine_id'] !== null) {
                $sub = (int) $row['substitute_medicine_id'];
                $allowed[$sub] = ($allowed[$sub] ?? 0) + $qty;
            }
        }
        return $allowed;
    }

    /**
     * The lines of several prescriptions, for the checkout page:
     * [prescription_id => [['name' => ..., 'quantity' => ...], ...]].
     */
    public function coverage(int $customerId, array $prescriptionIds): array
    {
        $coverage = [];
        foreach ($prescriptionIds as $prescriptionId) {
            $coverage[(int) $prescriptionId] = $this->fetchAll(
                'SELECT COALESCE(s.name, m.name) AS name, pi.prescribed_quantity AS quantity,
                        s.name AS substitute_name, m.name AS prescribed_name
                   FROM prescription_items pi
                   JOIN prescriptions p ON p.prescription_id = pi.prescription_id
                   JOIN medicines m     ON m.medicine_id = pi.medicine_id
              LEFT JOIN medicines s     ON s.medicine_id = pi.substitute_medicine_id
                  WHERE pi.prescription_id = :id AND p.customer_id = :customer
                  ORDER BY m.name',
                ['id' => (int) $prescriptionId, 'customer' => $customerId]
            );
        }
        return $coverage;
    }

    /**
     * Compare the prescription medicines in the cart with what one
     * prescription allows ($allowed from allowedQuantities()).
     * One row per Rx cart line: name, quantity, allows, state (COVER_*).
     * This is the same rule CustomerOrder::place() uses, so the checkout
     * page can show the result BEFORE "Place order" is pressed.
     */
    public static function coverageRows(array $cartLines, array $allowed): array
    {
        $rows = [];
        foreach ($cartLines as $line) {
            $medicine = $line['medicine'];
            if ((int) $medicine['requires_prescription'] !== 1) {
                continue;
            }

            $medicineId = (int) $medicine['medicine_id'];
            $allows     = $allowed[$medicineId] ?? 0;

            if (!isset($allowed[$medicineId])) {
                $state = self::COVER_MISSING;
            } elseif ($line['quantity'] > $allows) {
                $state = self::COVER_TOO_MANY;
            } else {
                $state = self::COVER_OK;
            }

            $rows[] = [
                'name'     => $medicine['name'],
                'quantity' => (int) $line['quantity'],
                'allows'   => $allows,
                'state'    => $state,
            ];
        }
        return $rows;
    }

    /** The words for one coverage row on the checkout page. */
    public static function coverageLabel(array $row): string
    {
        if ($row['state'] === self::COVER_OK) {
            return 'Covered, allows ' . $row['allows'];
        }
        if ($row['state'] === self::COVER_TOO_MANY) {
            return 'Cart quantity above prescribed (allows ' . $row['allows'] . ')';
        }
        return 'Not on this prescription';
    }

    /**
     * Everything the checkout page needs about prescriptions, for the
     * person the order is for ($memberId NULL = the account holder):
     *   'prescriptions' usable ones for that person, soonest to expire first
     *   'coverage'      [prescription_id => coverageRows()]
     *   'selected'      the prescription to pre-select (0 = none)
     *   'anyCoversAll'  true if at least one prescription covers every Rx line
     *   'uncovered'     names of the Rx lines the selected one does not cover
     *
     * Pre-selection order: $preferredId (the prescription the customer came
     * from, or chose before an error) if it is in the list; otherwise the
     * first one that covers every line; otherwise the one that covers the
     * most lines (on a tie, the one that expires first).
     */
    public function checkoutPlan(int $customerId, ?int $memberId, array $cartLines, int $preferredId): array
    {
        $prescriptions = $this->usableForPerson($customerId, $memberId);

        // How many Rx lines are in the cart.
        $rxCount = count(self::coverageRows($cartLines, []));

        // Check the cart against each prescription.
        $coverage     = [];
        $coveredCount = [];
        foreach ($prescriptions as $prescription) {
            $id   = (int) $prescription['prescription_id'];
            $rows = self::coverageRows($cartLines, $this->allowedQuantities($customerId, $id));

            $covered = 0;
            foreach ($rows as $row) {
                if ($row['state'] === self::COVER_OK) {
                    $covered++;
                }
            }
            $coverage[$id]     = $rows;
            $coveredCount[$id] = $covered;
        }

        // Is there one prescription that covers everything?
        $anyCoversAll = false;
        $firstFull    = 0;
        foreach ($coveredCount as $id => $covered) {
            if ($covered === $rxCount) {
                $anyCoversAll = true;
                $firstFull    = $id;
                break;   // the list is soonest-to-expire first
            }
        }

        // Which one to pre-select.
        $selected = 0;
        if (isset($coverage[$preferredId])) {
            $selected = $preferredId;
        } elseif ($firstFull > 0) {
            $selected = $firstFull;
        } else {
            $best = -1;
            foreach ($coveredCount as $id => $covered) {
                if ($covered > $best) {   // ">" keeps the earlier (sooner to expire) one on a tie
                    $best     = $covered;
                    $selected = $id;
                }
            }
        }

        // The lines the selected one does not cover (all of them if none).
        $uncovered = [];
        $rows = $selected > 0 ? $coverage[$selected] : self::coverageRows($cartLines, []);
        foreach ($rows as $row) {
            if ($row['state'] !== self::COVER_OK) {
                $uncovered[] = $row['name'];
            }
        }

        return [
            'prescriptions' => $prescriptions,
            'coverage'      => $coverage,
            'selected'      => $selected,
            'anyCoversAll'  => $anyCoversAll,
            'uncovered'     => $uncovered,
        ];
    }

    /**
     * For the cart page: [medicine_id => the usable prescription that
     * covers this line, or null]. "Covers" means the medicine is on it and
     * the cart quantity is within the prescribed quantity. Any person's
     * prescription counts here; the person is chosen at checkout.
     * $rxLines is CustomerCart::rxLines() ([medicine_id => quantity]).
     */
    public function cartCoverage(int $customerId, array $rxLines): array
    {
        $usable = $this->usableForCustomer($customerId);   // soonest to expire first

        $allowedById = [];
        foreach ($usable as $prescription) {
            $id = (int) $prescription['prescription_id'];
            $allowedById[$id] = $this->allowedQuantities($customerId, $id);
        }

        $result = [];
        foreach ($rxLines as $medicineId => $quantity) {
            $result[$medicineId] = null;
            foreach ($usable as $prescription) {
                $allowed = $allowedById[(int) $prescription['prescription_id']];
                if (isset($allowed[$medicineId]) && $quantity <= $allowed[$medicineId]) {
                    $result[$medicineId] = $prescription;
                    break;
                }
            }
        }
        return $result;
    }

    /**
     * Who a prescription is for, as a member id: null = the account holder
     * (family_member_id NULL, or their own 'Self' row), otherwise the
     * family member's id.
     */
    public static function personKey(array $prescription): ?int
    {
        if ($prescription['family_member_id'] === null
            || $prescription['member_relationship'] === Status::RELATIONSHIP_SELF) {
            return null;
        }
        return (int) $prescription['family_member_id'];
    }

    /* ==================================================================
     * Writing
     * ================================================================== */

    /**
     * Save a new prescription as Pending and tell the customer it arrived,
     * in ONE transaction (two tables: prescriptions + notifications).
     * $memberId NULL = for the account holder. $fileName is the generated
     * name only (never a path). Throws if the insert fails.
     */
    public function create(int $customerId, ?int $memberId, string $fileName, string $notes): int
    {
        $db = $this->db();
        $db->beginTransaction();
        try {
            $id = $this->insertRow([
                'customer_id'      => $customerId,
                'family_member_id' => $memberId,
                'image_path'       => $fileName,
                'customer_notes'   => $notes === '' ? null : $notes,
                'status'           => Status::RX_PENDING,
            ]);

            // Tell the customer, and every Active pharmacist (they review it).
            $notification = new Notification();
            $notification->sendToCustomer(
                $customerId,
                'notify_prescriptions',
                'Prescription received, waiting for review',
                'We received prescription #' . $id . '. A pharmacist will review it soon.'
            );
            $notification->sendToRole(
                Status::ROLE_PHARMACIST,
                'New prescription #' . $id,
                'A new prescription is waiting in the queue.'
            );

            $db->commit();
            return $id;
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /* ==================================================================
     * Display helpers
     * ================================================================== */

    public static function label(string $status): string
    {
        return self::LABELS[$status] ?? $status;
    }

    public static function tone(string $status): string
    {
        return self::TONES[$status] ?? 'pending';
    }

    /** "You" or "Kamal Wijesinghe (Father)". */
    public static function whoFor(array $prescription): string
    {
        if (self::personKey($prescription) === null) {
            return 'You';
        }
        return $prescription['member_name'] . ' (' . $prescription['member_relationship'] . ')';
    }

    /**
     * Live availability of one items() row, using the shared sellable
     * stock rule: "In stock (N)", "Low stock (N)" (below the medicine's
     * reorder level, as on the Inventory screens) or "Out of stock".
     */
    public static function availability(array $item): string
    {
        $stock = (int) $item['stock'];
        if ($stock < 1 || $item['medicine_status'] !== Status::MEDICINE_ACTIVE) {
            return 'Out of stock';
        }
        if ($stock < (int) $item['reorder_level']) {
            return 'Low stock (' . $stock . ')';
        }
        return 'In stock (' . $stock . ')';
    }

    /** An Approved prescription whose 24 hours have run out. */
    public static function isExpired(array $prescription): bool
    {
        return $prescription['status'] === Status::RX_APPROVED
            && $prescription['valid_until'] !== null
            && strtotime($prescription['valid_until']) <= time();
    }
}
