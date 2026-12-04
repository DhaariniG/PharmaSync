<?php
/** Six-digit collection codes. Only a keyed verifier and random nonce live in the DB.
 * A local key outside public/ permits the owner to redisplay their code safely.
 */
class PickupCode extends Model
{
    public const MAX_ATTEMPTS = 5;
    public const LOCK_SECONDS = 900;

    private static function key(): string
    {
        $path = STORAGE_PATH . '/pickup-code.key';
        $file = fopen($path, 'c+b');
        if (!$file) throw new RuntimeException('Collection code storage unavailable. Contact the pharmacy.');
        try {
            if (!flock($file, LOCK_EX)) throw new RuntimeException('Collection code storage unavailable.');
            $key = stream_get_contents($file);
            if ($key === '') {
                $key = random_bytes(32);
                if (fwrite($file, $key) !== 32 || !fflush($file)) throw new RuntimeException('Collection code storage unavailable.');
                @chmod($path, 0600);
            }
            if (strlen($key) !== 32) throw new RuntimeException('Collection code storage unavailable. Contact the pharmacy.');
            return $key;
        } finally { flock($file, LOCK_UN); fclose($file); }
    }

    public static function derive(int $id, string $nonce, string $key): string
    {
        $digest = hash_hmac('sha256', 'pickup:' . $id . ':' . $nonce, $key);
        return str_pad((string) (hexdec(substr($digest, 0, 7)) % 1000000), 6, '0', STR_PAD_LEFT);
    }
    public static function verifier(int $id, string $code, string $key): string
    {
        return hash_hmac('sha256', 'verify:' . $id . ':' . $code, $key);
    }
    public static function expiry(?string $slot, ?int $now = null): string
    {
        $now = $now ?? time();
        return date('Y-m-d H:i:s', max($now, (int) strtotime($slot ?? '')) + 7 * 86400);
    }
    public static function isCurrent(array $order, ?int $now = null): bool
    {
        return !empty($order['pickup_code_hash']) && !empty($order['pickup_code_nonce']) && empty($order['pickup_verified_at'])
            && strtotime((string) $order['pickup_code_expires_at']) > ($now ?? time());
    }
    /** Called with an order row locked by the transaction. */
    public function issue(array $order): void
    {
        if (!$this->db()->inTransaction()) throw new LogicException('Order transaction required.');
        $id = (int) $order['order_id'];
        $nonce = bin2hex(random_bytes(16));
        $key = self::key();
        $hash = self::verifier($id, self::derive($id, $nonce, $key), $key);
        $slot = empty($order['pickup_date']) ? null : $order['pickup_date'] . ' ' . $order['pickup_time'];
        $this->exec('UPDATE online_orders SET pickup_code_nonce = :nonce, pickup_code_hash = :hash, pickup_code_expires_at = :expiry,
            pickup_code_attempts = 0, pickup_code_locked_until = NULL, pickup_verified_at = NULL WHERE order_id = :id',
            ['nonce' => $nonce, 'hash' => $hash, 'expiry' => self::expiry($slot), 'id' => $id]);
    }
    /** Only used by the customer controller after its ownership-scoped lookup. */
    public function reveal(array $order): ?string
    {
        if ($order['status'] !== Status::ORDER_READY_FOR_PICKUP || $order['delivery_method'] !== Status::METHOD_PICKUP || !self::isCurrent($order)) return null;
        $key = self::key();
        $code = self::derive((int) $order['order_id'], $order['pickup_code_nonce'], $key);
        return hash_equals($order['pickup_code_hash'], self::verifier((int) $order['order_id'], $code, $key)) ? $code : null;
    }
    /** Existing ready orders / expired codes: the owner may issue a new one. */
    public function renew(int $customerId, int $orderId): void
    {
        $db = $this->db(); $db->beginTransaction();
        try {
            $order = $this->fetchOne('SELECT * FROM online_orders WHERE order_id = :id AND customer_id = :customer FOR UPDATE', ['id' => $orderId, 'customer' => $customerId]);
            if (!$order || $order['status'] !== Status::ORDER_READY_FOR_PICKUP || $order['delivery_method'] !== Status::METHOD_PICKUP) throw new RuntimeException('A code is available only for your ready pickup orders.');
            if (!empty($order['pickup_code_locked_until']) && strtotime($order['pickup_code_locked_until']) > time()) throw new RuntimeException('Collection code temporarily locked. Try again in 15 minutes.');
            if ($this->reveal($order) === null) $this->issue($order);
            $db->commit();
        } catch (Throwable $e) { $db->rollBack(); throw $e; }
    }
    /** Must run under the handover row lock. Return errors (do not throw) so failed attempts commit. */
    public function verify(array $order, string $code): ?string
    {
        if (!$this->db()->inTransaction()) throw new LogicException('Order transaction required.');
        $now = time();
        if (!empty($order['pickup_code_locked_until']) && strtotime($order['pickup_code_locked_until']) > $now) return 'Too many incorrect codes. Try again after ' . dt($order['pickup_code_locked_until']) . '.';
        if (!self::isCurrent($order, $now)) return 'Ask the customer to generate or renew their collection code in My Orders.';
        $id = (int) $order['order_id'];
        if (!preg_match('/^\d{6}$/D', $code) || !hash_equals($order['pickup_code_hash'], self::verifier($id, $code, self::key()))) {
            $attempts = empty($order['pickup_code_locked_until']) ? (int) $order['pickup_code_attempts'] + 1 : 1;
            $locked = $attempts >= self::MAX_ATTEMPTS;
            $this->exec('UPDATE online_orders SET pickup_code_attempts = :n, pickup_code_locked_until = :until WHERE order_id = :id',
                ['n' => $attempts, 'until' => $locked ? date('Y-m-d H:i:s', $now + self::LOCK_SECONDS) : null, 'id' => $id]);
            return $locked ? 'Too many incorrect codes. Try again in 15 minutes.' : 'Incorrect collection code. Check it with the customer.';
        }
        $this->exec('UPDATE online_orders SET pickup_verified_at = :now, pickup_code_hash = NULL, pickup_code_nonce = NULL,
            pickup_code_expires_at = NULL, pickup_code_attempts = 0, pickup_code_locked_until = NULL WHERE order_id = :id',
            ['now' => date('Y-m-d H:i:s', $now), 'id' => $id]);
        return null;
    }
}
