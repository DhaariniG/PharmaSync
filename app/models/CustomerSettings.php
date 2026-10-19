<?php

/**
 * CustomerSettings - one customer's choices (table customer_settings).
 * Owner: customer module.
 *
 *   notify_orders          send order notifications (Notification::sendToCustomer)
 *   notify_prescriptions   send prescription notifications
 *   notify_refills         column kept, not used: there are no refill reminders
 *   notify_offers          column kept, not used: promotions were removed (decision 15)
 *   password_changed_at    when the password was last changed (Profile page)
 *
 * Only notify_orders and notify_prescriptions are shown on the Settings
 * page, because only they change what the system does.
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

    /** The switches on the Settings page, with their wording. */
    public const NOTIFICATION_TYPES = [
        'notify_orders'        => ['Order updates', 'When an order is received, cancelled or changes status'],
        'notify_prescriptions' => ['Prescription updates', 'When a prescription is received, approved or rejected'],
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
