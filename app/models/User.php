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

    public function emailExists(string $email): bool
    {
        return $this->findByEmail($email) !== null;
    }

    /* ==================================================================
     * Account management (Admin)
     *
     * These return 'id' and 'name' (not user_id / full_name) because that
     * is what the admin account views read, and they never return
     * password_hash - it has no business on an admin page.
     * ================================================================== */

    /** One account for the admin detail page, or null. */
    public function find(int $id): ?array
    {
        return $this->fetchOne(
            'SELECT user_id AS id, full_name AS name, email, phone, address,
                    role, status, last_login, created_at
               FROM users
              WHERE user_id = :id
              LIMIT 1',
            ['id' => $id]
        );
    }

    /** Every account for the admin list - only the columns the list shows. */
    public function all(): array
    {
        return $this->fetchAll(
            'SELECT user_id AS id, full_name AS name, role, status, last_login
               FROM users
           ORDER BY created_at DESC'
        );
    }

    /** Everyone with one role, e.g. allWithRole(Status::ROLE_PHARMACIST). */
    public function allWithRole(string $role): array
    {
        return $this->fetchAll(
            'SELECT user_id AS id, full_name AS name, email, phone, role, status
               FROM users
              WHERE role = :role
           ORDER BY full_name',
            ['role' => $role]
        );
    }

    /**
     * Create an account of any role. The password is hashed here so no
     * caller can ever store it as typed. $data keys are users columns:
     * full_name, email, phone, address, role, status.
     * Returns the new user_id.
     */
    public function create(array $data, string $plainPassword): int
    {
        return $this->insertRow([
            'full_name'     => $data['full_name'],
            'email'         => strtolower(trim($data['email'])),
            'phone'         => $data['phone'],
            'address'       => $data['address'] ?? null,
            'password_hash' => password_hash($plainPassword, PASSWORD_BCRYPT),
            'role'          => $data['role'],
            'status'        => $data['status'] ?? Status::USER_ACTIVE,
        ]);
    }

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

    /**
     * Delete an account. Throws a PDOException when other tables still
     * reference the user (ON DELETE RESTRICT) - the caller decides what to
     * tell the admin.
     */
    public function delete(int $id): void
    {
        $this->exec('DELETE FROM users WHERE user_id = :id', ['id' => $id]);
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
