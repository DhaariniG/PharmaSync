<?php
/**
 * User - accounts for every role. Owner: authentication.
 *
 * Backed by the `users` and `customer_profiles` tables in
 * database/001_schema.sql. Demo accounts come from the database seed
 * files (see docs/SCHEMA.md, password Demo@1234).
 *
 * Every method returns rows in the same shape as the `users` table:
 *   user_id, full_name, email, phone, address, password_hash, role,
 *   status, last_login, created_at, date_of_birth
 */
class User extends Model
{
    protected string $table = 'users';

    /* ==================================================================
     * Lookups
     * ================================================================== */

    public function findByEmail(string $email): ?array
    {
        return $this->fetchOne(
            'SELECT u.*, cp.date_of_birth
               FROM users u
               LEFT JOIN customer_profiles cp ON cp.user_id = u.user_id
              WHERE u.email = :email
              LIMIT 1',
            ['email' => strtolower(trim($email))]
        );
    }

    /**
     * The user with this NIC, or null. The NIC is the login ID
     * (docs/NIC_CHANGE_PLAN.md, D1). Pass it through Nic::normalize()
     * first: the table only holds the 12-digit form.
     */
    public function findByNic(string $nic): ?array
    {
        return $this->fetchOne(
            'SELECT u.*, cp.date_of_birth
               FROM users u
               LEFT JOIN customer_profiles cp ON cp.user_id = u.user_id
              WHERE u.nic = :nic
              LIMIT 1',
            ['nic' => $nic]
        );
    }

    public function findById(int $id): ?array
    {
        return $this->fetchOne(
            'SELECT u.*, cp.date_of_birth
               FROM users u
               LEFT JOIN customer_profiles cp ON cp.user_id = u.user_id
              WHERE u.user_id = :id
              LIMIT 1',
            ['id' => $id]
        );
    }

    /**
     * The account's status right now ('Active', 'Inactive', ...), or null
     * if the account no longer exists. Used on every protected request
     * (Controller::requireAuth), so it reads one column by primary key.
     */
    public function currentStatus(int $id): ?string
    {
        $status = $this->fetchValue('SELECT status FROM users WHERE user_id = :id', ['id' => $id]);
        return $status === null ? null : (string) $status;
    }

    public function emailExists(string $email): bool
    {
        return $this->findByEmail($email) !== null;
    }

    /* ==================================================================
     * Account management
     *
     * The Admin's account screens use AdminAccount. Accounts are never
     * deleted - they are set Inactive (soft delete).
     * ================================================================== */

    /** Update an account's details (not its password). */
    public function update(int $id, array $data): void
    {
        $this->exec(
            'UPDATE users
                SET full_name = :full_name, email = :email, phone = :phone,
                    address = :address, role = :role, status = :status
              WHERE user_id = :id',
            [
                'full_name' => $data['full_name'],
                'email'     => strtolower(trim($data['email'])),
                'phone'     => $data['phone'],
                'address'   => $data['address'] ?? null,
                'role'      => $data['role'],
                'status'    => $data['status'],
                'id'        => $id,
            ]
        );
    }


    /* ==================================================================
     * Writes
     * ================================================================== */

    /**
     * Create a Customer account plus its customer_profiles row.
     * Returns the new user_id, or null if the insert failed.
     */
    public function registerCustomer(array $data): ?int
    {
        $row = [
            'full_name'     => $data['full_name'],
            'email'         => strtolower(trim($data['email'])),
            'phone'         => $data['phone'],
            'address'       => ($data['address'] ?? '') !== '' ? $data['address'] : null,
            'password_hash' => password_hash($data['password'], PASSWORD_BCRYPT),
            'role'          => Status::ROLE_CUSTOMER,
            'status'        => Status::USER_ACTIVE,
        ];
        $dob = ($data['date_of_birth'] ?? '') !== '' ? $data['date_of_birth'] : null;

        $db = $this->db();
        try {
            $db->beginTransaction();

            $userId = $this->insertRow($row);

            $this->exec(
                'INSERT INTO customer_profiles (user_id, date_of_birth)
                 VALUES (:user_id, :dob)',
                ['user_id' => $userId, 'dob' => $dob]
            );

            $db->commit();
            return $userId;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('registerCustomer failed: ' . $e->getMessage());
            return null;
        }
    }

    /* ==================================================================
     * Own profile (any role) - general methods any module can reuse
     * ================================================================== */

    /** Column sizes from docs/SCHEMA.md, for validating profile forms. */
    public const MAX_LENGTHS = ['full_name' => 150, 'email' => 150, 'phone' => 20];

    /** True if a DIFFERENT account already uses this email. */
    public function emailTakenByOther(string $email, int $userId): bool
    {
        return (int) $this->fetchValue(
            'SELECT COUNT(*) FROM users WHERE email = :email AND user_id <> :id',
            ['email' => strtolower(trim($email)), 'id' => $userId]
        ) > 0;
    }

    /** Save a user's own name, email and phone. Role and status never change here. */
    public function updateProfile(int $userId, string $fullName, string $email, string $phone): void
    {
        $this->exec(
            'UPDATE users SET full_name = :full_name, email = :email, phone = :phone
              WHERE user_id = :id',
            [
                'full_name' => $fullName,
                'email'     => strtolower(trim($email)),
                'phone'     => $phone,
                'id'        => $userId,
            ]
        );
    }

    /**
     * Change a user's own password. The current password must be right.
     * Returns false (and changes nothing) if it is wrong.
     */
    public function changePassword(int $userId, string $currentPassword, string $newPassword): bool
    {
        $hash = $this->fetchValue('SELECT password_hash FROM users WHERE user_id = :id', ['id' => $userId]);

        if ($hash === null || !password_verify($currentPassword, $hash)) {
            return false;
        }

        $this->exec(
            'UPDATE users SET password_hash = :hash WHERE user_id = :id',
            ['hash' => password_hash($newPassword, PASSWORD_BCRYPT), 'id' => $userId]
        );
        return true;
    }

    /** True if $password is this user's CURRENT password (the new one must differ). */
    public function isCurrentPassword(int $userId, string $password): bool
    {
        $hash = $this->fetchValue('SELECT password_hash FROM users WHERE user_id = :id', ['id' => $userId]);

        return $hash !== null && password_verify($password, $hash);
    }

    /**
     * The forced change (D7): save the new password AND switch the
     * "must change" flag off, in one UPDATE, so one can never happen
     * without the other.
     */
    public function setNewPasswordAndClearFlag(int $userId, string $newPassword): void
    {
        $this->exec(
            'UPDATE users SET password_hash = :hash, must_change_password = 0 WHERE user_id = :id',
            ['hash' => password_hash($newPassword, PASSWORD_BCRYPT), 'id' => $userId]
        );
    }

    public function recordLogin(int $userId): void
    {
        $this->exec('UPDATE users SET last_login = NOW() WHERE user_id = :id', ['id' => $userId]);
    }

    /* ==================================================================
     * Session shape
     * ================================================================== */

    /**
     * Turn a users row into the array Session::login() stores.
     *
     * 'id', 'role' and 'name' are the three keys every module relies on.
     * The rest is what the customer pages already read off the signed-in
     * user. Never put password_hash in the session.
     */
    public static function toSessionUser(array $row): array
    {
        return [
            'id'      => (int) $row['user_id'],
            'role'    => $row['role'],
            'name'    => $row['full_name'],
            'email'   => $row['email'],
            'phone'   => $row['phone'] ?? '',
            'address' => $row['address'] ?? '',
            'dob'     => $row['date_of_birth'] ?? null,
            // 1 = temporary password: every page sends them to "Change
            // password" first (Controller::__construct, D7).
            'must_change_password' => (int) ($row['must_change_password'] ?? 0) === 1,
        ];
    }

    /* ==================================================================
     * Password Resets
     * ================================================================== */

    public function createPasswordResetToken(string $email, string $token, string $expiresAt): bool
    {
        // 1. Delete previous tokens for this email first
        $this->exec("DELETE FROM password_resets WHERE email = :email", ['email' => $email]);

        // 2. Insert new token using Model's insertRow helper
        $id = $this->insertRow([
            'email'      => $email,
            'token'      => $token,
            'expires_at' => $expiresAt,
        ], 'password_resets');

        return $id > 0;
    }

    public function findPasswordResetToken(string $token): ?array
    {
        return $this->fetchOne(
            "SELECT * FROM password_resets WHERE token = :token AND expires_at > NOW() LIMIT 1",
            ['token' => $token]
        );
    }

    public function updatePasswordByEmail(string $email, string $newPasswordHash): bool
    {
        // Update user's password hash
        $this->exec(
            "UPDATE users SET password_hash = :hash WHERE email = :email",
            ['hash' => $newPasswordHash, 'email' => $email]
        );

        // Clear used reset tokens
        $this->exec("DELETE FROM password_resets WHERE email = :email", ['email' => $email]);

        return true;
    }
}
