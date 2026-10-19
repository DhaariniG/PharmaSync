<?php
/**
 * PharmacistProfile - the pharmacist's own extra details
 * (table pharmacist_profiles). Read only here: the licence number is set
 * by the Admin when the account is created. Name, email, phone and
 * password are changed through the shared User model.
 */
class PharmacistProfile extends Model
{
    protected string $table = 'pharmacist_profiles';

    /** The licence number, or null if none is recorded. */
    public function licenseNumber(int $userId): ?string
    {
        $value = $this->fetchValue(
            'SELECT license_number FROM pharmacist_profiles WHERE user_id = :id',
            ['id' => $userId]
        );
        return $value === null ? null : (string) $value;
    }
}
