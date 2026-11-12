<?php
/**
 * AdminPrescription - prescriptions for the Admin, READ ONLY
 * (SPEC section 7: Prescriptions - Admin "view").
 *
 * Only SELECTs: approving, rejecting and editing belong to the Pharmacist
 * (PharmacistPrescription). The image is sent by the shared
 * PrescriptionFile helper from AdminPrescriptionController::file().
 *
 * Tables: prescriptions, prescription_items, medicines, users,
 * family_members.
 */
class AdminPrescription extends Model
{
    /** Rows per page on the list. */
    public const PER_PAGE = 10;

    /** The joins every list query needs (customer and family member names). */
    private const LIST_FROM =
        ' FROM prescriptions p
          JOIN users u ON u.user_id = p.customer_id
     LEFT JOIN family_members fm ON fm.id = p.family_member_id';

    /**
     * WHERE + parameters for the filters. Shared by list() and count() so
     * the page count always matches the rows shown.
     * $filters keys: status, q (customer / family member name, or the
     * prescription id written as 12, #12 or RX-12).
     */
    private function listWhere(array $filters): array
    {
        $where  = [];
        $params = [];

        if ($filters['status'] !== '') {
            $where[] = 'p.status = :status';
            $params['status'] = $filters['status'];
        }
        if ($filters['q'] !== '') {
            // "RX-12" or "#12" -> 12. Not a number -> 0, which is never an id.
            $idText = preg_replace('/^(RX-|#)/i', '', $filters['q']);

            $where[] = '(u.full_name LIKE :q1 OR fm.name LIKE :q2 OR p.prescription_id = :qid)';
            $params['q1']  = '%' . $filters['q'] . '%';
            $params['q2']  = '%' . $filters['q'] . '%';
            $params['qid'] = ctype_digit($idText) ? (int) $idText : 0;
        }

        return [$where ? ' WHERE ' . implode(' AND ', $where) : '', $params];
    }

    /** One page of prescriptions, newest upload first. */
    public function list(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->listWhere($filters);

        // LIMIT/OFFSET are cast to int, so gluing them into the SQL is safe.
        return $this->fetchAll(
            'SELECT p.prescription_id, p.status, p.uploaded_at, p.reviewed_at, p.valid_until,
                    u.full_name AS customer_name, u.nic AS customer_nic,
                    fm.name AS member_name, fm.relationship AS member_relationship,
                    (SELECT COUNT(*) FROM prescription_items pi
                      WHERE pi.prescription_id = p.prescription_id) AS item_count'
            . self::LIST_FROM . $where .
            ' ORDER BY p.uploaded_at DESC, p.prescription_id DESC
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }

    public function count(array $filters): int
    {
        [$where, $params] = $this->listWhere($filters);

        return (int) $this->fetchValue('SELECT COUNT(*)' . self::LIST_FROM . $where, $params);
    }

    /** How many prescriptions are in each status (every status, 0 if none). */
    public function countsByStatus(): array
    {
        $counts = array_fill_keys(Status::RX_STATUSES, 0);

        $rows = $this->fetchAll('SELECT status, COUNT(*) AS total FROM prescriptions GROUP BY status');
        foreach ($rows as $row) {
            $counts[$row['status']] = (int) $row['total'];
        }
        return $counts;
    }

    /** One prescription with its customer, family member and reviewer, or null. */
    public function find(int $id): ?array
    {
        return $this->fetchOne(
            'SELECT p.*, u.full_name AS customer_name, u.nic AS customer_nic, u.email AS customer_email, u.phone AS customer_phone,
                    fm.name AS member_name, fm.relationship AS member_relationship,
                    reviewer.full_name AS pharmacist_name
               FROM prescriptions p
               JOIN users u              ON u.user_id = p.customer_id
          LEFT JOIN family_members fm     ON fm.id = p.family_member_id
          LEFT JOIN users reviewer        ON reviewer.user_id = p.pharmacist_id
              WHERE p.prescription_id = :id',
            ['id' => $id]
        );
    }

    /** The medicines the pharmacist listed on it, with any substitute. */
    public function items(int $id): array
    {
        return $this->fetchAll(
            'SELECT pi.prescribed_quantity, pi.prescribed_dosage, pi.instructions,
                    pi.fulfillment_status, m.name AS medicine_name, s.name AS substitute_name
               FROM prescription_items pi
               JOIN medicines m ON m.medicine_id = pi.medicine_id
          LEFT JOIN medicines s ON s.medicine_id = pi.substitute_medicine_id
              WHERE pi.prescription_id = :id
              ORDER BY pi.prescription_item_id',
            ['id' => $id]
        );
    }
}
