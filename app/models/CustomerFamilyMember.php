<?php

/**
 * People an account holder can order medicine for: themselves and any family
 * members they add. A prescription is uploaded for one of these, so the
 * patient name shown on screen comes from a real record rather than a guess.
 *
 * FULL CRUD lives here (customer module, Mithun):
 *   create()  - add a family member
 *   forUser() / find()  - read
 *   update()  - edit name, relationship, date of birth, notes
 *   delete()  - remove a member and their health flags
 *
 * Each member carries their OWN known allergies and chronic conditions,
 * stored as "health flags": addFlag() / deleteFlag(). The account holder is
 * simply the member whose relationship is 'Self', so the Health Profile card
 * on the profile page and a member's own card use the same storage.
 *
 * Tables: family_members and family_member_health_flags
 * (database/003_add_customer_profile_tables.sql).
 */
class CustomerFamilyMember extends Model
{
    protected string $table = 'family_members';

    /** Health flags are a child table, so they need their own name. */
    protected string $flagTable = 'family_member_health_flags';

    public const RELATIONSHIPS = Status::RELATIONSHIPS;

    /** A health flag is one of these. 'allergy' and 'condition' match the ENUM. */
    public const FLAG_TYPES = Status::FLAG_TYPES;

    /**
     * Turn NULL notes / date_of_birth into '' so the views can print them
     * without checking for NULL first.
     */
    private function normalise(array $member): array
    {
        $member['notes'] = (string) ($member['notes'] ?? '');
        $member['date_of_birth'] = (string) ($member['date_of_birth'] ?? '');
        $member['flags'] = is_array($member['flags'] ?? null) ? $member['flags'] : [];
        return $member;
    }

    /* ==================================================================
     * READ
     * ================================================================== */

    /** Every member on this account, the account holder first. */
    public function forUser(int $userId): array
    {
        $members = $this->fetchAll(
            "SELECT id, user_id, name, relationship, date_of_birth, notes
               FROM {$this->table}
              WHERE user_id = :user_id
           ORDER BY (relationship = :self) DESC, name",
            ['user_id' => $userId, 'self' => Status::RELATIONSHIP_SELF]
        );

        // Every account has a 'Self' record. A newly registered account
        // gets it here, the first time anything asks for its members.
        if (!in_array(Status::RELATIONSHIP_SELF, array_column($members, 'relationship'), true)
            && $this->createAccountHolder($userId)) {
            return $this->forUser($userId);
        }

        foreach ($members as $i => $m) {
            $members[$i] = $this->normalise($m);
            $members[$i]['flags'] = $this->fetchAll(
                "SELECT id, type, value
                   FROM {$this->flagTable}
                  WHERE member_id = :member_id
               ORDER BY type, value",
                ['member_id' => (int) $m['id']]
            );
        }

        return $members;
    }

    /**
     * Look one up, but only within this account. Used to check that a patient
     * really belongs to the person making the request.
     */
    public function find(int $userId, int $id): ?array
    {
        foreach ($this->forUser($userId) as $m) {
            if ((int) $m['id'] === $id) {
                return $m;
            }
        }
        return null;
    }

    /** The account holder's own record, i.e. the member marked 'Self'. */
    public function accountHolder(int $userId): ?array
    {
        foreach ($this->forUser($userId) as $m) {
            if ($m['relationship'] === Status::RELATIONSHIP_SELF) {
                return $m;
            }
        }
        return null;
    }

    /** "Father — Kamal Wijesinghe", or just the name when it is the account holder. */
    public function label(int $userId, ?int $id): string
    {
        if (!$id) {
            return 'Not specified';
        }
        $m = $this->find($userId, (int) $id);
        if (!$m) {
            return 'Unknown';
        }
        return $m['relationship'] === Status::RELATIONSHIP_SELF
            ? $m['name']
            : $m['relationship'] . ' — ' . $m['name'];
    }

    /* ==================================================================
     * CREATE
     * ================================================================== */

    /**
     * Insert the 'Self' row for an account from its users row.
     * Returns false if the account does not exist.
     */
    private function createAccountHolder(int $userId): bool
    {
        $account = $this->fetchOne(
            'SELECT u.full_name, cp.date_of_birth
               FROM users u
               LEFT JOIN customer_profiles cp ON cp.user_id = u.user_id
              WHERE u.user_id = :id',
            ['id' => $userId]
        );

        if (!$account) {
            return false;
        }

        $this->insertRow([
            'user_id'       => $userId,
            'name'          => mb_substr($account['full_name'], 0, 80),
            'relationship'  => Status::RELATIONSHIP_SELF,
            'date_of_birth' => $account['date_of_birth'],
            'notes'         => '',
        ]);

        return true;
    }

    public function create(int $userId, array $data): array
    {
        $relationship = self::cleanRelationship($data['relationship'] ?? '');

        // Only one account holder. A second 'Self' becomes 'Other'.
        if ($relationship === Status::RELATIONSHIP_SELF && $this->accountHolder($userId)) {
            $relationship = 'Other';
        }

        $name  = mb_substr(trim((string) ($data['name'] ?? '')), 0, 80);
        $dob   = self::cleanDate($data['date_of_birth'] ?? '');
        $notes = mb_substr(trim((string) ($data['notes'] ?? '')), 0, 255);

        $id = $this->insertRow([
            'user_id'       => $userId,
            'name'          => $name,
            'relationship'  => $relationship,
            'date_of_birth' => $dob !== '' ? $dob : null,
            'notes'         => $notes,
        ]);

        return $this->find($userId, $id) ?? [
            'id'            => $id,
            'user_id'       => $userId,
            'name'          => $name,
            'relationship'  => $relationship,
            'date_of_birth' => $dob,
            'notes'         => $notes,
            'flags'         => [],
        ];
    }

    /* ==================================================================
     * UPDATE
     * ================================================================== */

    /**
     * Edit one member. Returns the updated record, or null if the id does
     * not belong to this account.
     *
     * The account holder stays the account holder: 'Self' can neither be
     * given away nor taken by another member.
     */
    public function update(int $userId, int $id, array $data): ?array
    {
        $existing = $this->find($userId, $id);
        if (!$existing) {
            return null;
        }

        $relationship = self::cleanRelationship($data['relationship'] ?? $existing['relationship']);

        if ($existing['relationship'] === Status::RELATIONSHIP_SELF) {
            $relationship = Status::RELATIONSHIP_SELF;                 // cannot be demoted
        } elseif ($relationship === Status::RELATIONSHIP_SELF) {
            $relationship = $existing['relationship'];   // cannot be promoted
        }

        $changes = [
            'name'          => mb_substr(trim((string) ($data['name'] ?? $existing['name'])), 0, 80),
            'relationship'  => $relationship,
            'date_of_birth' => self::cleanDate($data['date_of_birth'] ?? $existing['date_of_birth']),
            'notes'         => mb_substr(trim((string) ($data['notes'] ?? $existing['notes'])), 0, 255),
        ];

        if ($changes['name'] === '') {
            return null;
        }

        $this->exec(
            "UPDATE {$this->table}
                SET name = :name,
                    relationship = :relationship,
                    date_of_birth = :date_of_birth,
                    notes = :notes
              WHERE id = :id AND user_id = :user_id",
            [
                'name'          => $changes['name'],
                'relationship'  => $changes['relationship'],
                'date_of_birth' => $changes['date_of_birth'] !== '' ? $changes['date_of_birth'] : null,
                'notes'         => $changes['notes'],
                'id'            => $id,
                'user_id'       => $userId,
            ]
        );

        return $this->find($userId, $id);
    }

    /* ==================================================================
     * DELETE
     * ================================================================== */

    /**
     * How many orders and prescriptions name this member, for this
     * customer only: ['orders' => n, 'prescriptions' => n].
     *
     * WHY: family_members has no status column, so it cannot be "soft
     * deleted". Both foreign keys are ON DELETE SET NULL, so deleting a
     * member who has history would quietly turn those orders and
     * prescriptions into "for the account holder". So a member with
     * history is never deleted.
     */
    public function historyCount(int $userId, int $id): array
    {
        $params = ['member' => $id, 'customer' => $userId];

        return [
            'orders' => (int) $this->fetchValue(
                'SELECT COUNT(*) FROM online_orders WHERE family_member_id = :member AND customer_id = :customer',
                $params
            ),
            'prescriptions' => (int) $this->fetchValue(
                'SELECT COUNT(*) FROM prescriptions WHERE family_member_id = :member AND customer_id = :customer',
                $params
            ),
        ];
    }

    /**
     * Remove a member and every health flag attached to them.
     * Never the account holder ('Self'), and never a member with orders or
     * prescriptions (historyCount). The caller checks both first and
     * explains why; this method refuses again as a safety net.
     */
    public function delete(int $userId, int $id): bool
    {
        $member = $this->find($userId, $id);
        if (!$member || !self::isDeletable($member)) {
            return false;
        }

        $history = $this->historyCount($userId, $id);
        if ($history['orders'] > 0 || $history['prescriptions'] > 0) {
            return false;
        }

        // Flags go first in case the FK is created without ON DELETE CASCADE.
        $this->exec(
            "DELETE FROM {$this->flagTable} WHERE member_id = :member_id",
            ['member_id' => $id]
        );

        return $this->exec(
            "DELETE FROM {$this->table} WHERE id = :id AND user_id = :user_id",
            ['id' => $id, 'user_id' => $userId]
        ) > 0;
    }

    /** The account holder's own record must always exist. */
    public static function isDeletable(array $member): bool
    {
        return ($member['relationship'] ?? '') !== Status::RELATIONSHIP_SELF;
    }

    /* ==================================================================
     * Health flags - allergies and chronic conditions, per member
     * ================================================================== */

    /** One member's flags of a given type, e.g. flagsOf($member, 'allergy'). */
    public static function flagsOf(array $member, string $type): array
    {
        return array_values(array_filter(
            $member['flags'] ?? [],
            fn($f) => ($f['type'] ?? '') === $type
        ));
    }

    public static function allergiesOf(array $member): array
    {
        return self::flagsOf($member, Status::FLAG_ALLERGY);
    }

    public static function conditionsOf(array $member): array
    {
        return self::flagsOf($member, Status::FLAG_CONDITION);
    }

    /**
     * Record a known allergy or chronic condition against one member.
     * Returns the new flag, or null if the member is not on this account,
     * the value is empty, or the same flag is already recorded.
     */
    public function addFlag(int $userId, int $memberId, string $type, string $value): ?array
    {
        $type  = in_array($type, self::FLAG_TYPES, true) ? $type : Status::FLAG_ALLERGY;
        $value = mb_substr(trim($value), 0, 120);

        if ($value === '') {
            return null;
        }

        $member = $this->find($userId, $memberId);
        if (!$member) {
            return null;
        }

        // No duplicates, case-insensitively.
        foreach (self::flagsOf($member, $type) as $existing) {
            if (mb_strtolower($existing['value']) === mb_strtolower($value)) {
                return null;
            }
        }

        $id = $this->insertRow([
            'member_id' => $memberId,
            'type'      => $type,
            'value'     => $value,
        ], $this->flagTable);

        return ['id' => $id, 'type' => $type, 'value' => $value];
    }

    /** Remove one allergy or condition from one member. */
    public function deleteFlag(int $userId, int $memberId, int $flagId): bool
    {
        if (!$this->find($userId, $memberId)) {
            return false;
        }

        return $this->exec(
            "DELETE FROM {$this->flagTable} WHERE id = :id AND member_id = :member_id",
            ['id' => $flagId, 'member_id' => $memberId]
        ) > 0;
    }

    /* ==================================================================
     * Small validators, kept here so the controller stays thin
     * ================================================================== */

    public static function cleanRelationship(string $value): string
    {
        return in_array($value, self::RELATIONSHIPS, true) ? $value : 'Other';
    }

    /** 'YYYY-MM-DD' if it is a real, non-future date; '' otherwise. */
    public static function cleanDate($value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        $date = DateTime::createFromFormat('Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            return '';
        }

        return $date->format('Y-m-d') > date('Y-m-d') ? '' : $value;
    }
}
