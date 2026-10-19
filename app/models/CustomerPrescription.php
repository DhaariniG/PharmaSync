<?php
/**
 * CustomerPrescription - the customer's own prescriptions.
 * Owner: Customer module. (The Pharmacist reviews them through
 * PharmacistPrescription.)
 *
 * Tables: prescriptions, prescription_items (read only here),
 *         family_members (who the prescription is for), online_orders
 *         (to see if a prescription is already used).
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

    /** The medicines the pharmacist read off it (empty until reviewed). */
    public function items(int $customerId, int $prescriptionId): array
    {
        return $this->fetchAll(
            'SELECT pi.prescribed_quantity, pi.prescribed_dosage, pi.instructions, pi.fulfillment_status,
                    m.name, s.name AS substitute_name
               FROM prescription_items pi
               JOIN prescriptions p ON p.prescription_id = pi.prescription_id
               JOIN medicines m     ON m.medicine_id = pi.medicine_id
          LEFT JOIN medicines s     ON s.medicine_id = pi.substitute_medicine_id
              WHERE pi.prescription_id = :id AND p.customer_id = :customer
              ORDER BY m.name',
            ['id' => $prescriptionId, 'customer' => $customerId]
        );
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

    /** An Approved prescription whose 24 hours have run out. */
    public static function isExpired(array $prescription): bool
    {
        return $prescription['status'] === Status::RX_APPROVED
            && $prescription['valid_until'] !== null
            && strtotime($prescription['valid_until']) <= time();
    }
}
