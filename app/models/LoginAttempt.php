<?php
/**
 * LoginAttempt - slows down password guessing (migration 029).
 *
 * Every failed login is one row. While an account has 5 failures, or an IP
 * address has 20, in the last 15 minutes, the login is refused even with
 * the right password. The page shows the same message as any other failed
 * login, so it does not reveal whether the NIC exists. A successful login
 * clears that account's rows.
 */
class LoginAttempt extends Model
{
    protected string $table = 'login_attempts';

    public const WINDOW_MINUTES  = 15;
    public const MAX_PER_ACCOUNT = 5;
    public const MAX_PER_IP      = 20;

    /** True when this account or this IP address has failed too often lately. */
    public function isBlocked(?int $userId, string $ip): bool
    {
        $since = date('Y-m-d H:i:s', time() - self::WINDOW_MINUTES * 60);

        if ($userId !== null) {
            $forAccount = (int) $this->fetchValue(
                'SELECT COUNT(*) FROM login_attempts WHERE user_id = :user AND attempted_at >= :since',
                ['user' => $userId, 'since' => $since]
            );
            if ($forAccount >= self::MAX_PER_ACCOUNT) {
                return true;
            }
        }

        $forIp = (int) $this->fetchValue(
            'SELECT COUNT(*) FROM login_attempts WHERE ip_address = :ip AND attempted_at >= :since',
            ['ip' => $ip, 'since' => $since]
        );
        return $forIp >= self::MAX_PER_IP;
    }

    /** One failed login ($userId null = the NIC matched no account). */
    public function recordFailure(?int $userId, string $ip): void
    {
        $this->insertRow([
            'user_id'      => $userId,
            'ip_address'   => mb_substr($ip, 0, 45),
            'attempted_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /** After a successful login the account starts again from zero. */
    public function clearFor(int $userId): void
    {
        $this->exec('DELETE FROM login_attempts WHERE user_id = :user', ['user' => $userId]);
    }
}
