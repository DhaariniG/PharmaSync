<?php
/**
 * SystemSetting - the `system_settings` key/value table. Shared by every
 * module that needs a rule the Admin can change. Owner: Admin.
 *
 *   (new SystemSetting())->get('near_expiry_days', 30)
 *   (new SystemSetting())->nearExpiryDays()
 *
 * The Admin edits the values on the Settings screen. If a row is missing
 * or holds rubbish, get() returns the default, so a page never breaks.
 */
class SystemSetting extends Model
{
    protected string $table = 'system_settings';

    /* The keys that exist, so nobody types them by hand. */
    public const NEAR_EXPIRY_DAYS         = 'near_expiry_days';
    public const PRESCRIPTION_VALID_HOURS = 'prescription_valid_hours';
    public const MIN_SHELF_LIFE_DAYS      = 'min_shelf_life_days';

    /** Allowed range for each integer setting: key => [min, max]. */

    public const RANGES = [
        self::NEAR_EXPIRY_DAYS         => [1, 365],
        self::PRESCRIPTION_VALID_HOURS => [1, 168],
        self::MIN_SHELF_LIFE_DAYS      => [1, 60],
    ];

    /** The stored value as a string, or $default if the key is not there. */
    public function get(string $key, ?string $default = null): ?string
    {
        $value = $this->fetchValue(
            'SELECT setting_value FROM system_settings WHERE setting_key = :setting_key',
            ['setting_key' => $key]
        );
        return $value === null ? $default : (string) $value;
    }

    /**
     * An integer setting, checked against its range. Anything missing or
     * out of range gives $default instead.
     */
    public function getInt(string $key, int $default): int
    {
        $value = $this->get($key);
        if ($value === null || filter_var($value, FILTER_VALIDATE_INT) === false) {
            return $default;
        }

        $value = (int) $value;
        [$min, $max] = self::RANGES[$key] ?? [PHP_INT_MIN, PHP_INT_MAX];
        return $value >= $min && $value <= $max ? $value : $default;
    }

    /** Near-expiry window in days. Falls back to the NEAR_EXPIRY_DAYS constant. */
    public function nearExpiryDays(): int
    {
        return $this->getInt(self::NEAR_EXPIRY_DAYS, NEAR_EXPIRY_DAYS);
    }

    /** How long an approved prescription is valid, in hours. */
    public function prescriptionValidHours(): int
    {
        return $this->getInt(self::PRESCRIPTION_VALID_HOURS, Status::RX_VALID_HOURS);
    }

    /** Every setting row with the name of who changed it last (Settings screen). */
    public function all(): array
    {
        return $this->fetchAll(
            'SELECT s.setting_key, s.setting_value, s.description, s.updated_at, u.full_name AS updated_by_name
               FROM system_settings s
          LEFT JOIN users u ON u.user_id = s.updated_by
              ORDER BY s.setting_key'
        );
    }

    /**
     * Save one value. The row is created if it is missing (INSERT ... ON
     * DUPLICATE KEY UPDATE works because setting_key is UNIQUE).
     */
    public function set(string $key, string $value, int $userId): void
    {
        $this->exec(
            'INSERT INTO system_settings (setting_key, setting_value, updated_by)
             VALUES (:setting_key, :setting_value, :updated_by)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value),
                                     updated_by    = VALUES(updated_by),
                                     updated_at    = NOW()',
            ['setting_key' => $key, 'setting_value' => $value, 'updated_by' => $userId]
        );
    }

    /**
     * audit_log.module has no "System" value, so each setting is logged
     * under the module whose behaviour it changes.
     */
    public const AUDIT_MODULES = [
        self::NEAR_EXPIRY_DAYS         => Status::MODULE_INVENTORY,
        self::PRESCRIPTION_VALID_HOURS => Status::MODULE_PRESCRIPTION,
        self::MIN_SHELF_LIFE_DAYS      => Status::MODULE_INVENTORY,
    ];

    /**
     * Save the CHANGED values and one audit row per change in ONE
     * transaction, so the log never disagrees with the table.
     * $changes: key => ['old' => ..., 'new' => ...].
     */
    public function saveChanges(array $changes, int $userId): void
    {
        $db = $this->db();
        $db->beginTransaction();

        try {
            foreach ($changes as $key => $change) {
                $this->set($key, (string) $change['new'], $userId);

                (new AuditLog())->record(Status::ACTION_UPDATE, self::AUDIT_MODULES[$key] ?? Status::MODULE_USER_MANAGEMENT,
                    'Changed setting ' . $key . ' from ' . $change['old'] . ' to ' . $change['new']);
            }

            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }
}
