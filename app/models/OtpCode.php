<?php
/**
 * OtpCode - one-time 6-digit codes (table otp_codes, migration 020).
 * Used by "Forgot password" and by "claim my counter record" when a
 * customer registers with a NIC that already has a record without a
 * password (docs/NIC_CHANGE_PLAN.md, D6b and D9).
 *
 *   $result = (new OtpCode())->issue($userId, Status::OTP_RESET_PASSWORD);
 *   if ($result['ok']) { ... put $result['code'] in the SMS ... }
 *   else               { ... "wait $result['wait_seconds'] seconds" ... }
 *
 *   $outcome = (new OtpCode())->verify($userId, Status::OTP_RESET_PASSWORD, $typedCode);
 *   // OtpCode::OK, INVALID, EXPIRED or LOCKED
 *
 * Security rules, and WHY:
 *   - Only a HASH of the code is stored (password_hash), like a password:
 *     someone who reads the table still cannot use a code.
 *   - The plain code exists only in issue()'s return value, so the caller
 *     can put it in the SMS. It is never logged or written to audit_log.
 *   - random_int() makes the code: it is the PHP function meant for
 *     security (rand() and mt_rand() can be predicted).
 *   - A code dies after 10 minutes, after 5 wrong tries, or once it is used.
 *   - One code per user and purpose (UNIQUE key): a new request REPLACES
 *     the old one, so an old SMS stops working.
 *   - 60 seconds must pass between two requests, so nobody can flood a
 *     person's phone with messages.
 *   - Every time is taken from the database clock (NOW()), so the expiry
 *     and cooldown checks all use the same clock.
 */
class OtpCode extends Model
{
    protected string $table = 'otp_codes';

    public const CODE_LENGTH      = 6;
    public const EXPIRY_MINUTES   = 10;
    public const MAX_ATTEMPTS     = 5;
    public const COOLDOWN_SECONDS = 60;

    /** What verify() can answer. */
    public const OK      = 'ok';        // right code: it is now used up
    public const INVALID = 'invalid';   // wrong, used or no code at all
    public const EXPIRED = 'expired';   // older than 10 minutes
    public const LOCKED  = 'locked';    // 5 wrong tries: the code is dead

    /**
     * Make a new code for this user and purpose, replacing any old one.
     *
     * Returns ONE of:
     *   ['ok' => true,  'code' => '048213']        send this code by SMS
     *   ['ok' => false, 'wait_seconds' => 42]      asked again too soon
     */
    public function issue(int $userId, string $purpose): array
    {
        $this->checkPurpose($purpose);

        // 1. Cooldown: how many seconds ago was the last code made?
        //    (null = this user has no code for this purpose yet)
        $secondsAgo = $this->fetchValue(
            'SELECT TIMESTAMPDIFF(SECOND, created_at, NOW())
               FROM otp_codes
              WHERE user_id = :user_id AND purpose = :purpose',
            ['user_id' => $userId, 'purpose' => $purpose]
        );

        if ($secondsAgo !== null && (int) $secondsAgo < self::COOLDOWN_SECONDS) {
            return ['ok' => false, 'wait_seconds' => self::COOLDOWN_SECONDS - (int) $secondsAgo];
        }

        // 2. A random number 0-999999, written with 6 digits ('000042').
        $code = str_pad((string) random_int(0, 999999), self::CODE_LENGTH, '0', STR_PAD_LEFT);

        // 3. Save ONLY its hash. If a row for this user and purpose already
        //    exists (the UNIQUE key), ON DUPLICATE KEY UPDATE overwrites it:
        //    new hash, tries back to 0, new expiry, not used, new created_at.
        $this->exec(
            'INSERT INTO otp_codes (user_id, purpose, code_hash, attempts, expires_at, used_at, created_at)
             VALUES (:user_id, :purpose, :code_hash, 0, NOW() + INTERVAL :minutes MINUTE, NULL, NOW())
             ON DUPLICATE KEY UPDATE
                 code_hash  = VALUES(code_hash),
                 attempts   = 0,
                 expires_at = VALUES(expires_at),
                 used_at    = NULL,
                 created_at = VALUES(created_at)',
            [
                'user_id'   => $userId,
                'purpose'   => $purpose,
                'code_hash' => password_hash($code, PASSWORD_DEFAULT),
                'minutes'   => self::EXPIRY_MINUTES,
            ]
        );

        return ['ok' => true, 'code' => $code];
    }

    /**
     * Check a code the person typed. Returns OK, INVALID, EXPIRED or LOCKED.
     * The screens later show ONE message for every failure
     * ("Invalid or expired code."), so nobody learns which part was wrong.
     */
    public function verify(int $userId, string $purpose, string $typedCode): string
    {
        $this->checkPurpose($purpose);

        $row = $this->fetchOne(
            'SELECT otp_id, code_hash, attempts, used_at,
                    expires_at <= NOW() AS is_expired
               FROM otp_codes
              WHERE user_id = :user_id AND purpose = :purpose',
            ['user_id' => $userId, 'purpose' => $purpose]
        );

        if ($row === null || $row['used_at'] !== null) {
            return self::INVALID;                   // never sent, or already used
        }
        if ((int) $row['attempts'] >= self::MAX_ATTEMPTS) {
            return self::LOCKED;                    // dead, even with the right code
        }
        if ((int) $row['is_expired'] === 1) {
            return self::EXPIRED;
        }

        // Count this try BEFORE checking the code. The WHERE makes the
        // database refuse a 6th try, so even two requests at the same
        // moment can never get more than 5 tries in total.
        $counted = $this->exec(
            'UPDATE otp_codes SET attempts = attempts + 1
              WHERE otp_id = :id AND attempts < :max AND used_at IS NULL',
            ['id' => $row['otp_id'], 'max' => self::MAX_ATTEMPTS]
        );
        if ($counted === 0) {
            return self::LOCKED;                    // another request took the last try
        }

        if (!password_verify(trim($typedCode), $row['code_hash'])) {
            return self::INVALID;
        }

        // Right code: mark it used. "used_at IS NULL" makes sure only ONE
        // request can ever use it, so the same code never works twice.
        $marked = $this->exec(
            'UPDATE otp_codes SET used_at = NOW() WHERE otp_id = :id AND used_at IS NULL',
            ['id' => $row['otp_id']]
        );

        return $marked === 1 ? self::OK : self::INVALID;
    }

    /** A purpose must be one of the ENUM values (Status::OTP_PURPOSES). */
    private function checkPurpose(string $purpose): void
    {
        if (!in_array($purpose, Status::OTP_PURPOSES, true)) {
            throw new InvalidArgumentException('Unknown OTP purpose: ' . $purpose);
        }
    }
}

