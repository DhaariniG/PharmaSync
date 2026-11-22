<?php
/**
 * PharmacistCustomer - customer RECORDS as the pharmacist manages them at
 * the counter (NIC change, D5 and D6a). Owner: Pharmacist.
 *
 * A "record" is a users row with role Customer. It may have no password
 * (made at the counter, cannot log in) or a password (an online account).
 *
 * Every query here is limited to role = Customer AND is_walk_in = 0: the
 * "Walk-in Customer" row and staff accounts never appear, and any id that
 * is not a real customer gives null (the controller turns that into 404).
 *
 * The NIC passed in must already be the 12-digit form (Nic::normalize) and
 * the mobile the 07XXXXXXXX form (Mobile::normalize).
 */
class PharmacistCustomer extends Model
{
    protected string $table = 'users';

    /** The search shows at most this many records. */
    public const SEARCH_LIMIT = 50;

    /** Length of the temporary password (at least 10, as agreed). */
    private const TEMP_PASSWORD_LENGTH = 12;

    /**
     * Letters and digits that cannot be mixed up when read aloud or typed
     * from a slip of paper (no 0/O, 1/l/I).
     */
    private const TEMP_PASSWORD_CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';

    /** The columns every screen here needs. has_password is 1 for an online account. */
    private const COLUMNS = 'u.user_id, u.nic, u.full_name, u.phone, u.status, u.created_at,
                             u.password_hash IS NOT NULL AS has_password, u.must_change_password';

    /**
     * Find records by name, NIC or mobile ('' = the newest records).
     * A NIC or mobile typed in any accepted form is also matched exactly.
     */
    public function search(string $q): array
    {
        $params = ['role' => Status::ROLE_CUSTOMER];
        $where  = 'u.role = :role AND u.is_walk_in = 0';

        if ($q !== '') {
            // One placeholder per use: real prepared statements cannot reuse a name.
            $where .= ' AND (u.full_name LIKE :q1 OR u.nic LIKE :q2 OR u.phone LIKE :q3
                             OR u.nic = :nic OR u.phone = :mobile)';
            $params += [
                'q1'     => '%' . $q . '%',
                'q2'     => '%' . $q . '%',
                'q3'     => '%' . $q . '%',
                'nic'    => Nic::normalize($q) ?? '',
                'mobile' => Mobile::normalize($q) ?? '',
            ];
        }

        return $this->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM users u WHERE ' . $where . '
              ORDER BY u.created_at DESC, u.user_id DESC
              LIMIT ' . self::SEARCH_LIMIT,
            $params
        );
    }

    /** One customer record, or null (also for staff, the Walk-in row or a wrong id). */
    public function find(int $userId): ?array
    {
        return $this->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM users u
              WHERE u.user_id = :id AND u.role = :role AND u.is_walk_in = 0',
            ['id' => $userId, 'role' => Status::ROLE_CUSTOMER]
        );
    }

    /**
     * Whoever has this NIC, of ANY role, or null. The counter sale uses it to
     * tell "a customer we can link to" from "a NIC that belongs to staff".
     */
    public function findAnyByNic(string $nic): ?array
    {
        return $this->fetchOne(
            'SELECT u.user_id, u.full_name, u.phone, u.role, u.status, u.is_walk_in,
                    u.password_hash IS NOT NULL AS has_password
               FROM users u WHERE u.nic = :nic',
            ['nic' => $nic]
        );
    }

    /** True if a counter sale may be linked to this row (an Active customer, not the Walk-in row). */
    public static function canBuyAtCounter(array $row): bool
    {
        return $row['role'] === Status::ROLE_CUSTOMER
            && $row['status'] === Status::USER_ACTIVE
            && (int) $row['is_walk_in'] === 0;
    }

    /** True if ANY user already has this NIC. */
    public function nicTaken(string $nic): bool
    {
        return $this->findAnyByNic($nic) !== null;
    }

    /**
     * Make a customer RECORD at the counter: Customer, Active, NO password
     * (so it cannot log in) and no email. Plus its customer_profiles row,
     * like a self-registered customer. One transaction. Returns the new id.
     */
    public function createRecord(string $fullName, string $nic, string $mobile): int
    {
        $db = $this->db();
        $db->beginTransaction();

        try {
            $userId = $this->insertRow([
                'nic'           => $nic,
                'full_name'     => $fullName,
                'phone'         => $mobile,
                'email'         => null,
                'password_hash' => null,
                'role'          => Status::ROLE_CUSTOMER,
                'status'        => Status::USER_ACTIVE,
            ]);
            $this->insertRow(['user_id' => $userId], 'customer_profiles');

            $db->commit();
            return $userId;
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /**
     * Change the name and mobile of a record WITHOUT a password. A customer
     * with an online account keeps their own details (profile page, where a
     * mobile change needs their password), so the WHERE refuses them.
     * Returns true if the row was changed.
     */
    public function updateRecord(int $userId, string $fullName, string $mobile): bool
    {
        return $this->exec(
            'UPDATE users SET full_name = :name, phone = :phone
              WHERE user_id = :id AND role = :role AND is_walk_in = 0 AND password_hash IS NULL',
            ['name' => $fullName, 'phone' => $mobile, 'id' => $userId, 'role' => Status::ROLE_CUSTOMER]
        ) === 1;
    }

    /**
     * Give a record online access (D6a): a random TEMPORARY password and
     * must_change_password = 1, so the customer chooses their own at the
     * first login. BOTH places that can do this use this one method: the
     * Customers page and a counter sale with "Give online access" ticked
     * (follow-up 6B), so the rules live in one place only.
     *
     * The WHERE repeats every rule (Customer, Active, no password yet, not
     * the Walk-in row), so it can never overwrite an existing account's
     * password, whatever the form sent. The audit row says what happened,
     * never the password.
     *
     * Returns the temporary password (to show ONCE), or null if nothing was
     * changed. $source says where it was done, for the audit row.
     */
    public function upgrade(int $userId, string $source): ?string
    {
        $password = self::temporaryPassword();

        $changed = $this->exec(
            'UPDATE users SET password_hash = :hash, must_change_password = 1
              WHERE user_id = :id AND role = :role AND status = :active
                AND is_walk_in = 0 AND password_hash IS NULL',
            [
                'hash'   => password_hash($password, PASSWORD_BCRYPT),
                'id'     => $userId,
                'role'   => Status::ROLE_CUSTOMER,
                'active' => Status::USER_ACTIVE,
            ]
        ) === 1;

        if (!$changed) {
            return null;
        }

        // Never the password itself: only what happened.
        (new AuditLog())->record(Status::ACTION_UPDATE, Status::MODULE_USER_MANAGEMENT,
            'Gave online access to customer record #' . $userId
            . ' (temporary password, must change at first login, ' . $source . ')');

        return $password;
    }

    /** A random temporary password: random_int() picks each character (secure randomness). */
    private static function temporaryPassword(): string
    {
        $chars    = self::TEMP_PASSWORD_CHARS;
        $password = '';
        for ($i = 0; $i < self::TEMP_PASSWORD_LENGTH; $i++) {
            $password .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $password;
    }
}
