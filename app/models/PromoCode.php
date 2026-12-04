<?php
/** Database-backed promotions and shared order price calculation. */
class PromoCode extends Model
{
    /** Read current promo. FOR UPDATE serializes checkout against other uses and admin changes. */
    public function active(string $code, bool $lock = false): ?array
    {
        if ($lock && !$this->db()->inTransaction()) {
            throw new LogicException('A checkout transaction is required.');
        }
        $row = $this->fetchOne('SELECT * FROM promo_codes WHERE code = :code' . ($lock ? ' FOR UPDATE' : ''),
            ['code' => $code]);
        return $row !== null && self::state($row) === 'Available' ? $row : null;
    }

    /** Dates are inclusive, using the application's Asia/Colombo timezone. */
    public static function state(array $row, ?string $today = null): string
    {
        $today = $today ?? date('Y-m-d');
        if ($row['deleted_at'] !== null) return 'Deleted';
        if (!(int) $row['active']) return 'Inactive';
        if ((float) $row['discount_pct'] <= 0 || (float) $row['discount_pct'] > 100) return 'Invalid';
        if ($row['starts_on'] !== null && $row['starts_on'] > $today) return 'Scheduled';
        if ($row['expires_on'] !== null && $row['expires_on'] < $today) return 'Expired';
        if ($row['usage_limit'] !== null && (int) $row['used_count'] >= (int) $row['usage_limit']) return 'Limit reached';
        return 'Available';
    }

    /** Called only inside the order transaction after locking and validating the code. */
    public function consume(string $code): void
    {
        if (!$this->db()->inTransaction()) throw new LogicException('A checkout transaction is required.');
        $row = $this->active($code, true);
        if ($row === null || $this->exec('UPDATE promo_codes SET used_count = used_count + 1 WHERE code = :code', ['code' => $code]) !== 1) {
            throw new RuntimeException('Your promo code is no longer available. Return to your cart to remove or replace it.');
        }
    }

    public function availableOffers(): array
    {
        return array_values(array_filter($this->fetchAll('SELECT * FROM promo_codes WHERE active = 1 AND deleted_at IS NULL ORDER BY discount_pct DESC, code'),
            static fn(array $row): bool => self::state($row) === 'Available'));
    }

    public function allForAdmin(): array
    {
        return $this->fetchAll('SELECT * FROM promo_codes ORDER BY deleted_at IS NOT NULL, code');
    }

    public function findCode(string $code): ?array
    {
        return $this->fetchOne('SELECT * FROM promo_codes WHERE code = :code', ['code' => $code]);
    }

    /** Parse and validate server-side, independent of HTML form validation. */
    public static function validateDetails(array $input): array
    {
        $code = strtoupper(trim($input['code'] ?? ''));
        if (!preg_match('/^[A-Z0-9_-]{1,30}$/D', $code)) {
            throw new DomainException('Use 1–30 letters, numbers, hyphens or underscores for the code.');
        }
        $pct = trim($input['discount_pct'] ?? '');
        if (!preg_match('/^\d{1,3}(?:\.\d{1,2})?$/D', $pct) || (float) $pct <= 0 || (float) $pct > 100) {
            throw new DomainException('Enter a discount from 0.01 to 100 with at most two decimal places.');
        }
        $dates = [];
        foreach (['starts_on', 'expires_on'] as $field) {
            $value = trim($input[$field] ?? '');
            if ($value !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)
                || (int) substr($value, 0, 4) < 1000
                || !checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4)))) {
                throw new DomainException('Enter valid start and expiry dates.');
            }
            $dates[$field] = $value === '' ? null : $value;
        }
        if ($dates['starts_on'] !== null && $dates['expires_on'] !== null && $dates['starts_on'] > $dates['expires_on']) {
            throw new DomainException('The expiry date cannot be before the start date.');
        }
        $limit = trim($input['usage_limit'] ?? '');
        if ($limit !== '' && (!preg_match('/^[1-9][0-9]{0,8}$/D', $limit))) {
            throw new DomainException('Enter a usage limit from 1 to 999999999, or leave it blank for unlimited uses.');
        }
        $active = $input['active'] ?? '0';
        if (!in_array($active, ['0', '1'], true)) throw new DomainException('Choose a valid activation status.');
        return ['code' => $code, 'discount_pct' => $pct, 'active' => (int) $active,
            'usage_limit' => $limit === '' ? null : (int) $limit] + $dates;
    }

    public function createCode(array $details): void
    {
        try {
            $this->insertRow($details + ['used_count' => 0], 'promo_codes');
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                throw new DomainException('This code already exists (including deleted promotions). Choose a different code.');
            }
            throw $e;
        }
    }

    /** Code text is immutable so order history cannot be reassigned to another promotion. */
    public function updateCode(array $details): void
    {
        $this->change($details['code'], function (array $row) use ($details): void {
            if ($details['usage_limit'] !== null && $details['usage_limit'] < (int) $row['used_count']) {
                throw new DomainException('Usage limit cannot be lower than the number of orders already placed using this code.');
            }
            $this->exec('UPDATE promo_codes SET discount_pct = :discount_pct, active = :active,
                starts_on = :starts_on, expires_on = :expires_on, usage_limit = :usage_limit WHERE code = :code', $details);
        });
    }

    public function setActive(string $code, bool $active): void
    {
        $this->change($code, function () use ($code, $active): void {
            $this->exec('UPDATE promo_codes SET active = :active WHERE code = :code', ['active' => (int) $active, 'code' => $code]);
        });
    }

    /** Soft delete permanently retires the code and preserves the audit/usage history. */
    public function deleteCode(string $code): void
    {
        $this->change($code, function () use ($code): void {
            $this->exec('UPDATE promo_codes SET active = 0, deleted_at = :deleted WHERE code = :code',
                ['code' => $code, 'deleted' => date('Y-m-d H:i:s')]);
        });
    }

    private function change(string $code, callable $operation): void
    {
        $db = $this->db();
        $db->beginTransaction();
        try {
            $row = $this->fetchOne('SELECT * FROM promo_codes WHERE code = :code FOR UPDATE', ['code' => $code]);
            if ($row === null || $row['deleted_at'] !== null) throw new DomainException('Promo code not found or already deleted.');
            $operation($row);
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    public function usageSummary(string $code): array
    {
        return $this->fetchOne('SELECT COUNT(*) AS order_count, COALESCE(SUM(discount), 0) AS discount_total
            FROM online_orders WHERE promo_code = :code', ['code' => $code]);
    }

    public function usageHistory(string $code, int $offset = 0): array
    {
        return $this->fetchAll('SELECT o.order_id, o.order_reference, o.customer_id, o.created_at, o.status,
            o.discount_pct, o.discount, o.total_amount, u.full_name AS customer_name
            FROM online_orders o JOIN users u ON u.user_id = o.customer_id
            WHERE o.promo_code = :code ORDER BY o.order_id DESC LIMIT 20 OFFSET ' . max(0, $offset), ['code' => $code]);
    }

    /** Tax applies to the discounted medicine subtotal, not the original subtotal. */
    public static function totals(float $subtotal, float $pct = 0, float $delivery = 0): array
    {
        $subtotal = round($subtotal, 2);
        $discount = round($subtotal * max(0, min(100, $pct)) / 100, 2);
        $net = $subtotal - $discount;
        $tax = round($net * TAX_RATE, 2);
        return ['subtotal' => $subtotal, 'discount' => $discount, 'tax' => $tax,
            'total' => round($net + $tax + $delivery, 2)];
    }
}
