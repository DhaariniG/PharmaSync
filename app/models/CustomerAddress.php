<?php

/**
 * Saved delivery addresses.
 *
 * Full CRUD: create(), forUser()/find(), update(), delete(), plus
 * setDefault() for the one address the checkout page pre-selects.
 *
 * Table: `addresses` (database/003_add_customer_profile_tables.sql).
 *
 * Deleting an address does NOT touch past orders: an order stores the
 * delivery address as text at the moment it was placed, so order history
 * stays correct even after the address is removed.
 */
class CustomerAddress extends Model
{
    protected string $table = 'addresses';

    public const LABELS = ['Home', 'Work', 'Other'];

    /** Turn NULL columns into '' / bool so the views need no NULL checks. */
    private function normalise(array $address): array
    {
        $address['label']      = (string) ($address['label'] ?? 'Other');
        $address['city']       = (string) ($address['city'] ?? '');
        $address['postcode']   = (string) ($address['postcode'] ?? '');
        $address['phone']      = (string) ($address['phone'] ?? '');
        $address['is_default'] = !empty($address['is_default']);
        return $address;
    }

    /* ==================================================================
     * READ
     * ================================================================== */

    public function forUser(int $userId): array
    {
        $rows = $this->fetchAll(
            "SELECT id, user_id, label, line1, city, postcode, phone, is_default
               FROM {$this->table}
              WHERE user_id = :user_id
           ORDER BY is_default DESC, id",
            ['user_id' => $userId]
        );

        foreach ($rows as $i => $row) {
            $rows[$i] = $this->normalise($row);
        }

        return $rows;
    }

    public function find(int $userId, int $id): ?array
    {
        foreach ($this->forUser($userId) as $a) {
            if ((int) $a['id'] === $id) {
                return $a;
            }
        }
        return null;
    }

    /* ==================================================================
     * CREATE
     * ================================================================== */

    public function create(int $userId, array $data): ?array
    {
        $fields = self::clean($data);

        if ($fields['line1'] === '' || $fields['city'] === '') {
            return null;
        }

        // The very first address is the default, whatever the form said.
        $makeDefault = !empty($data['is_default']) || count($this->forUser($userId)) === 0;

        $id = $this->insertRow($fields + [
            'user_id'    => $userId,
            'is_default' => 0,
        ]);

        if ($makeDefault) {
            $this->setDefault($userId, $id);
        }

        return $this->find($userId, $id);
    }

    /* ==================================================================
     * UPDATE
     * ================================================================== */

    public function update(int $userId, int $id, array $data): ?array
    {
        $existing = $this->find($userId, $id);
        if (!$existing) {
            return null;
        }

        $fields = self::clean($data + $existing);

        if ($fields['line1'] === '' || $fields['city'] === '') {
            return null;
        }

        $this->exec(
            "UPDATE {$this->table}
                SET label = :label, line1 = :line1, city = :city,
                    postcode = :postcode, phone = :phone
              WHERE id = :id AND user_id = :user_id",
            $fields + ['id' => $id, 'user_id' => $userId]
        );

        if (!empty($data['is_default'])) {
            $this->setDefault($userId, $id);
        }

        return $this->find($userId, $id);
    }

    /** Make one address the default and clear the flag on all the others. */
    public function setDefault(int $userId, int $id): bool
    {
        if (!$this->find($userId, $id)) {
            return false;
        }

        $this->exec(
            "UPDATE {$this->table} SET is_default = 0 WHERE user_id = :user_id",
            ['user_id' => $userId]
        );

        return $this->exec(
            "UPDATE {$this->table} SET is_default = 1 WHERE id = :id AND user_id = :user_id",
            ['id' => $id, 'user_id' => $userId]
        ) > 0;
    }

    /* ==================================================================
     * DELETE
     * ================================================================== */

    /**
     * Remove an address. If it was the default and others remain, the next
     * one is promoted, so the checkout page always has something selected.
     */
    public function delete(int $userId, int $id): bool
    {
        $address = $this->find($userId, $id);
        if (!$address) {
            return false;
        }

        $removed = $this->exec(
            "DELETE FROM {$this->table} WHERE id = :id AND user_id = :user_id",
            ['id' => $id, 'user_id' => $userId]
        ) > 0;

        if ($removed && $address['is_default']) {
            $remaining = $this->forUser($userId);
            if ($remaining) {
                $this->setDefault($userId, (int) $remaining[0]['id']);
            }
        }

        return $removed;
    }

    /* ------------------------------------------------------------------ */

    /** Trim and cap every editable field. Keys match the table columns. */
    private static function clean(array $data): array
    {
        $label = (string) ($data['label'] ?? 'Other');

        return [
            'label'    => in_array($label, self::LABELS, true) ? $label : 'Other',
            'line1'    => mb_substr(trim((string) ($data['line1'] ?? '')), 0, 255),
            'city'     => mb_substr(trim((string) ($data['city'] ?? '')), 0, 100),
            'postcode' => mb_substr(trim((string) ($data['postcode'] ?? '')), 0, 20),
            'phone'    => mb_substr(trim((string) ($data['phone'] ?? '')), 0, 30),
        ];
    }
}
