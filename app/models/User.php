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
     * Returns the new user_id, or null if the insert failed (also when the
     * NIC or email was taken a moment ago: both are UNIQUE).
     *
     * $data keys: full_name, nic (12 digits, Nic::normalize), phone
     * (07XXXXXXXX, Mobile::normalize), email (null when not given), password.
     */
    public function registerCustomer(array $data): ?int
    {
        $email = trim((string) ($data['email'] ?? ''));

        $row = [
            'full_name'     => $data['full_name'],
            'nic'           => $data['nic'],
            // NULL, never '': email is UNIQUE and only NULL may repeat.
            'email'         => $email !== '' ? strtolower($email) : null,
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
            // Only the error type and code: a duplicate-key message would contain the NIC.
            error_log('registerCustomer failed: ' . get_class($e) . ' ' . $e->getCode());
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

    /**
     * Save a user's own name, email and phone. Role, status and the NIC
     * never change here (the NIC is not even in this UPDATE, so a crafted
     * form field cannot touch it). $email null = no email.
     */
    public function updateProfile(int $userId, string $fullName, ?string $email, string $phone): void
    {
        $email = trim((string) $email);

        $this->exec(
            'UPDATE users SET full_name = :full_name, email = :email, phone = :phone
              WHERE user_id = :id',
            [
                'full_name' => $fullName,
                'email'     => $email !== '' ? strtolower($email) : null,   // NULL, never '' (UNIQUE)
                'phone'     => $phone,
                'id'        => $userId,
            ]
        );
    }

    /**
     * The ONE set of rules for "My profile", shared by all five roles
     * (NIC change, Stage 5C), so the five profile pages can never disagree:
     *   - full name: required, at most 150 characters
     *   - mobile: Mobile::normalize() (stored as 07XXXXXXXX)
     *   - email: optional; empty saves NULL; if given, valid and not used
     *     by another account
     *   - a CHANGED mobile needs the current password (the mobile receives
     *     the password-reset codes, so changing it is like changing the
     *     password); a wrong or missing password refuses the whole save
     *   - the NIC is never read from the form and never changed here
     *
     * Returns ['errors' => [field => message]] when nothing was saved, or
     * ['errors' => [], 'saved' => [full_name, email, phone], 'mobile_changed' => bool].
     */
    public function saveOwnProfile(int $userId, string $fullName, string $mobileInput, string $emailInput, string $currentPassword): array
    {
        $fullName = trim($fullName);
        $email    = strtolower(trim($emailInput));
        $mobile   = Mobile::normalize($mobileInput);
        $errors   = [];

        if ($fullName === '') {
            $errors['full_name'] = 'Full name is required.';
        } elseif (mb_strlen($fullName) > self::MAX_LENGTHS['full_name']) {
            $errors['full_name'] = 'Full name must be ' . self::MAX_LENGTHS['full_name'] . ' characters or fewer.';
        }

        if ($mobile === null) {
            $errors['phone'] = 'Enter a valid mobile number, e.g. 077 123 4567.';
        }

        if ($email !== '') {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > self::MAX_LENGTHS['email']) {
                $errors['email'] = 'Enter a valid email address, or leave it empty.';
            } elseif ($this->emailTakenByOther($email, $userId)) {
                $errors['email'] = 'Another account already uses this email address.';
            }
        }

        // Only a mobile that really CHANGES needs the password.
        $current       = $this->fetchOne('SELECT phone, password_hash FROM users WHERE user_id = :id', ['id' => $userId]);
        $mobileChanged = $mobile !== null && $current !== null && $mobile !== $current['phone'];

        if ($mobileChanged) {
            if ($currentPassword === '') {
                $errors['current_password'] = 'Enter your current password to change your mobile number.';
            } elseif (!password_verify($currentPassword, (string) $current['password_hash'])) {
                $errors['current_password'] = 'Your current password is not correct, so nothing was saved.';
            }
        }

        if ($errors) {
            return ['errors' => $errors];
        }

        $this->updateProfile($userId, $fullName, $email !== '' ? $email : null, $mobile);

        return [
            'errors'         => [],
            'saved'          => ['full_name' => $fullName, 'email' => $email !== '' ? $email : null, 'phone' => $mobile],
            'mobile_changed' => $mobileChanged,
        ];
    }

    /**
     * The user_id of the one "Walk-in Customer" row (migration 022), or null
     * if it is missing. Always found by its flag, never by a typed number:
     * the id differs from one database to another.
     */
    public function walkInId(): ?int
    {
        $id = $this->fetchValue('SELECT user_id FROM users WHERE is_walk_in = 1 ORDER BY user_id LIMIT 1');

        return $id === null ? null : (int) $id;
    }

    /** True if this user has an email address (PayHere needs one, decision C3). */
    public function hasEmail(int $userId): bool
    {
        $email = $this->fetchValue('SELECT email FROM users WHERE user_id = :id', ['id' => $userId]);

        return $email !== null && trim((string) $email) !== '';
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

    /**
     * Register case c (D6b): give a counter record (no password yet) its
     * first password, after the one-time code was right. The WHERE repeats
     * every rule, so a record that already has a password, is inactive, is
     * not a Customer or is the Walk-in row can never be claimed, even by two
     * requests at the same moment. The name and mobile on file are kept.
     * Returns true if the password was set.
     */
    public function claimAccount(int $userId, string $newPassword): bool
    {
        return $this->exec(
            'UPDATE users
                SET password_hash = :hash, must_change_password = 0
              WHERE user_id = :id
                AND password_hash IS NULL
                AND is_walk_in = 0
                AND role = :role
                AND status = :status',
            [
                'hash'   => password_hash($newPassword, PASSWORD_BCRYPT),
                'id'     => $userId,
                'role'   => Status::ROLE_CUSTOMER,
                'status' => Status::USER_ACTIVE,
            ]
        ) === 1;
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

    /*
     * The old email reset (password_resets table, PHPMailer) was replaced by
     * NIC + mobile + one-time code in Stage 5B (D9): see OtpCode and
     * AuthenticationController::forgot(). The table and Mailer.php are kept
     * on purpose (decision C2); nothing reads or writes the table any more.
     */
}
