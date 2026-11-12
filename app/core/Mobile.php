<?php
/**
 * Mobile - checks and cleans a Sri Lankan MOBILE number.
 * The mobile is stored in users.phone (decision C1: no separate column)
 * and the one-time codes are "sent" to it (docs/NIC_CHANGE_PLAN.md, D3).
 *
 * Plain static methods, no state and no database, like Status and PayHere.
 *
 * People write the same number in several ways. We accept:
 *   0771234567      local form (this is what we store)
 *   +94771234567    international with +
 *   94771234567     international without +
 *   0094771234567   international with 00
 * Spaces and hyphens are removed first, so '077 123-4567' also works.
 * Everything is stored as 07XXXXXXXX: one form means one number can be
 * found and compared without guessing.
 *
 * A Sri Lankan mobile always starts 07 and has 10 digits. A landline
 * (e.g. 0112345678) is refused: an SMS cannot be sent to it.
 *
 *   Mobile::normalize('+94 77 123 4567') -> '0771234567'
 *   Mobile::normalize('0112345678')      -> null  (landline)
 *   Mobile::mask('0771234567')           -> '077****567'
 */
class Mobile
{
    /**
     * The number as 07XXXXXXXX, or null when it is not a Sri Lankan
     * mobile number. Use this before every save or comparison.
     */
    public static function normalize(string $input): ?string
    {
        // 1. Remove spaces and hyphens anywhere.
        $number = str_replace([' ', '-'], '', trim($input));

        // 2. Turn the international forms into the local one.
        //    The country code of Sri Lanka is 94; locally it is written as 0.
        if (str_starts_with($number, '+94')) {
            $number = '0' . substr($number, 3);      // +94771234567  -> 0771234567
        } elseif (str_starts_with($number, '0094')) {
            $number = '0' . substr($number, 4);      // 0094771234567 -> 0771234567
        } elseif (str_starts_with($number, '94')) {
            $number = '0' . substr($number, 2);      // 94771234567   -> 0771234567
        }

        // 3. Now it must be exactly 07 + 8 digits.
        if (!preg_match('/^07[0-9]{8}$/D', $number)) {
            return null;
        }

        return $number;
    }

    /**
     * Only the first 3 and last 3 digits, to confirm the number with the
     * person without showing all of it: '0771234567' -> '077****567'.
     */
    public static function mask(string $mobile): string
    {
        if (strlen($mobile) <= 6) {
            return str_repeat('*', strlen($mobile));   // too short to show any part
        }

        return substr($mobile, 0, 3)
            . str_repeat('*', strlen($mobile) - 6)
            . substr($mobile, -3);
    }
}
