<?php
/**
 * AdminAccount - user accounts as the Admin manages them. Owner: Admin.
 *
 * Tables: users, plus the role's profile table
 *   Pharmacist        -> pharmacist_profiles        (license_number)
 *   Delivery_Partner  -> delivery_partner_profiles  (vehicle_type, vehicle_number)
 *   Inventory_Manager -> no profile table
 *
 * Accounts are NEVER deleted (orders, prescriptions, the audit log...
 * point at users). They are set Inactive instead, which blocks login.
 */
class AdminAccount extends Model
{
    protected string $table = 'users';

    /** Rows per page on the Accounts list. */
    public const PER_PAGE = 10;

    /** Column sizes from docs/SCHEMA.md, checked before saving. */
    public const MAX_LENGTHS = [
        'full_name' => 150, 'email' => 150, 'phone' => 20, 'address' => 255,
        'license_number' => 50, 'vehicle_number' => 20,
    ];

    /* ==================================================================
     * List
     * ================================================================== */

    /** $filters keys: q (name, email or phone), role, status. */
    private function listWhere(array $filters): array
    {
        $where  = [];
        $params = [];

        if (($filters['q'] ?? '') !== '') {
            // One placeholder per use: real prepared statements cannot reuse a name.
            $where[] = '(u.full_name LIKE :q1 OR u.email LIKE :q2 OR u.phone LIKE :q3)';
            $params['q1'] = '%' . $filters['q'] . '%';
            $params['q2'] = '%' . $filters['q'] . '%';
            $params['q3'] = '%' . $filters['q'] . '%';
        }
        if (!empty($filters['role'])) {
            $where[] = 'u.role = :role';
            $params['role'] = $filters['role'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'u.status = :status';
            $params['status'] = $filters['status'];
        }

        $sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        return [$sql, $params];
    }

    /** One page of accounts, newest first. Never returns password_hash. */
    public function list(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->listWhere($filters);

        return $this->fetchAll(
            'SELECT u.user_id, u.full_name, u.email, u.phone, u.role, u.status, u.last_login, u.created_at
               FROM users u' . $where . '
              ORDER BY u.created_at DESC, u.user_id DESC
              LIMIT ' . max(0, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }

    public function count(array $filters): int
    {
        [$where, $params] = $this->listWhere($filters);

        return (int) $this->fetchValue('SELECT COUNT(*) FROM users u' . $where, $params);
    }

    /** Numbers for the summary cards. */
    public function summary(): array
    {
        $row = $this->fetchOne(
            'SELECT COUNT(*) AS total,
                    COALESCE(SUM(status = :active1), 0)                                AS active,
                    COALESCE(SUM(role = :pharmacist AND status = :active2), 0)         AS pharmacists,
                    COALESCE(SUM(role = :delivery AND status = :active3), 0)           AS delivery_partners,
                    COALESCE(SUM(role = :customer), 0)                                 AS customers
               FROM users',
            [
                'active1'    => Status::USER_ACTIVE,
                'active2'    => Status::USER_ACTIVE,
                'active3'    => Status::USER_ACTIVE,
                'pharmacist' => Status::ROLE_PHARMACIST,
                'delivery'   => Status::ROLE_DELIVERY_PARTNER,
                'customer'   => Status::ROLE_CUSTOMER,
            ]
        );
        return array_map('intval', $row);
    }

    /** Active accounts per role (dashboard): every role, 0 if none. */
    public function activeByRole(): array
    {
        $counts = array_fill_keys(Status::ROLES, 0);

        $rows = $this->fetchAll(
            'SELECT role, COUNT(*) AS total FROM users WHERE status = :active GROUP BY role',
            ['active' => Status::USER_ACTIVE]
        );
        foreach ($rows as $row) {
            $counts[$row['role']] = (int) $row['total'];
        }
        return $counts;
    }

    /* ==================================================================
     * One account
     * ================================================================== */

    /** One account with its profile details (if the role has any), or null. */
    public function find(int $userId): ?array
    {
        return $this->fetchOne(
            'SELECT u.user_id, u.full_name, u.email, u.phone, u.address, u.role, u.status,
                    u.last_login, u.created_at, u.updated_at,
                    pp.license_number,
                    dp.vehicle_type, dp.vehicle_number, dp.availability_status,
                    cp.date_of_birth
               FROM users u
          LEFT JOIN pharmacist_profiles pp       ON pp.user_id = u.user_id
          LEFT JOIN delivery_partner_profiles dp ON dp.user_id = u.user_id
          LEFT JOIN customer_profiles cp         ON cp.user_id = u.user_id
              WHERE u.user_id = :id',
            ['id' => $userId]
        );
    }

    /** True if ANY account already uses this email ($exceptId = the one being edited). */
    public function emailTaken(string $email, int $exceptId = 0): bool
    {
        return (int) $this->fetchValue(
            'SELECT COUNT(*) FROM users WHERE email = :email AND user_id <> :id',
            ['email' => strtolower(trim($email)), 'id' => $exceptId]
        ) > 0;
    }

    /** pharmacist_profiles.license_number is UNIQUE. */
    public function licenseTaken(string $licenseNumber): bool
    {
        return (int) $this->fetchValue(
            'SELECT COUNT(*) FROM pharmacist_profiles WHERE license_number = :license',
            ['license' => $licenseNumber]
        ) > 0;
    }

    /** How many Active Admin accounts exist (the last one can never be deactivated). */
    public function countActiveAdmins(): int
    {
        return (int) $this->fetchValue(
            'SELECT COUNT(*) FROM users WHERE role = :role AND status = :status',
            ['role' => Status::ROLE_ADMIN, 'status' => Status::USER_ACTIVE]
        );
    }

    /* ==================================================================
     * Writes
     * ================================================================== */

    /**
     * Create a STAFF account and, for Pharmacists and Delivery Partners, its
     * profile row - in ONE transaction, so there is never a pharmacist
     * without a licence number. Returns the new user_id; throws on error.
     *
     * $data keys:    full_name, email, phone, address, role
     * $profile keys: license_number (Pharmacist) or vehicle_type,
     *                vehicle_number (Delivery_Partner)
     */
    public function createStaff(array $data, string $plainPassword, array $profile): int
    {
        $db = $this->db();
        $db->beginTransaction();

        try {
            $userId = $this->insertRow([
                'full_name'     => $data['full_name'],
                'email'         => strtolower(trim($data['email'])),
                'phone'         => $data['phone'],
                'address'       => $data['address'],
                'password_hash' => password_hash($plainPassword, PASSWORD_BCRYPT),
                'role'          => $data['role'],
                'status'        => Status::USER_ACTIVE,
            ]);

            if ($data['role'] === Status::ROLE_PHARMACIST) {
                $this->insertRow([
                    'user_id'        => $userId,
                    'license_number' => $profile['license_number'],
                ], 'pharmacist_profiles');
            } elseif ($data['role'] === Status::ROLE_DELIVERY_PARTNER) {
                $this->insertRow([
                    'user_id'             => $userId,
                    'vehicle_type'        => $profile['vehicle_type'],
                    'vehicle_number'      => $profile['vehicle_number'],
                    'availability_status' => Status::PARTNER_UNAVAILABLE,
                ], 'delivery_partner_profiles');
            }

            $db->commit();
            return $userId;
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /** Update contact details. Role and status are never changed here. */
    public function updateDetails(int $userId, string $fullName, string $email, string $phone, ?string $address): void
    {
        $this->exec(
            'UPDATE users SET full_name = :full_name, email = :email, phone = :phone, address = :address
              WHERE user_id = :id',
            [
                'full_name' => $fullName,
                'email'     => strtolower(trim($email)),
                'phone'     => $phone,
                'address'   => $address,
                'id'        => $userId,
            ]
        );
    }

    /** Soft delete / undo: Active or Inactive. The row is never removed. */
    public function setStatus(int $userId, string $status): void
    {
        $this->exec(
            'UPDATE users SET status = :status WHERE user_id = :id',
            ['status' => $status, 'id' => $userId]
        );
    }
}
