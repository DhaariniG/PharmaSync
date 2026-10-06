<?php

/**
 * CustomerSettings - one customer's choices on the Settings page.
 * Owner: customer module. Table: database/007_add_customer_settings_table.sql
 *
 *   notify_orders          show order notifications
 *   notify_prescriptions   show prescription notifications
 *   notify_refills         show refill reminders
 *   notify_offers          show promotions and health tips
 *   password_changed_at    when the password was last changed from Settings
 *
 * A customer with no row yet simply gets DEFAULTS; the row is created the
 * first time they save.
 */
class CustomerSettings extends Model
{
    /** What a new account starts with: everything useful on, offers off. */
    public const DEFAULTS = [
        'notify_orders'        => 1,
        'notify_prescriptions' => 1,
        'notify_refills'       => 1,
        'notify_offers'        => 0,
        'password_changed_at'  => null,
    ];

    /** The four notification switches, with their Settings page wording. */
    public const NOTIFICATION_TYPES = [
        'notify_orders'        => ['Order updates', 'Packing, dispatch and delivery alerts'],
        'notify_prescriptions' => ['Prescription updates', 'Approvals, prepared items and suggested alternatives'],
        'notify_refills'       => ['Refill reminders', 'When a repeat medicine is running low'],
        'notify_offers'        => ['Offers and health tips', 'Occasional promotions and seasonal advice'],
    ];

    public function get(int $userId): array
    {
        $row = $this->fetchOne(
            'SELECT notify_orders, notify_prescriptions, notify_refills, notify_offers, password_changed_at
               FROM customer_settings WHERE user_id = :id',
            ['id' => $userId]
        );

        $settings = array_merge(self::DEFAULTS, $row ?? []);
        foreach (array_keys(self::NOTIFICATION_TYPES) as $key) {
            $settings[$key] = (int) $settings[$key];
        }
        return $settings;
    }

    /** Save some settings. Keys not in DEFAULTS are ignored. */
    public function save(int $userId, array $changes): void
    {
        $settings = array_merge($this->get($userId), array_intersect_key($changes, self::DEFAULTS));

        $this->exec(
            'INSERT INTO customer_settings
                (user_id, notify_orders, notify_prescriptions, notify_refills, notify_offers, password_changed_at)
             VALUES (:id, :o, :p, :r, :f, :pw)
             ON DUPLICATE KEY UPDATE
                notify_orders = VALUES(notify_orders), notify_prescriptions = VALUES(notify_prescriptions),
                notify_refills = VALUES(notify_refills), notify_offers = VALUES(notify_offers),
                password_changed_at = VALUES(password_changed_at)',
            [
                'id' => $userId,
                'o'  => $settings['notify_orders'],
                'p'  => $settings['notify_prescriptions'],
                'r'  => $settings['notify_refills'],
                'f'  => $settings['notify_offers'],
                'pw' => $settings['password_changed_at'],
            ]
        );
    }
}
