<?php
/**
 * DeliveryPartnerProfile - the partner's vehicle details
 * (table delivery_partner_profiles). Read only here: the Admin sets them
 * when creating the account. Name, email, phone and password are changed
 * through the shared User model.
 */
class DeliveryPartnerProfile extends Model
{
    protected string $table = 'delivery_partner_profiles';

    /** vehicle_type, vehicle_number, availability_status, or null if none is recorded. */
    public function find(int $userId): ?array
    {
        return $this->fetchOne(
            'SELECT vehicle_type, vehicle_number, availability_status
               FROM delivery_partner_profiles WHERE user_id = :id',
            ['id' => $userId]
        );
    }
}
