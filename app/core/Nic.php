<?php
/**
 * Nic - checks and cleans a Sri Lankan National Identity Card number.
 * The NIC is the login ID for every role (docs/NIC_CHANGE_PLAN.md, D1).
 *
 * Plain static methods, no state and no database, like Status and PayHere.
 *
 * Two formats exist:
 *   new (12 digits)       YYYY DDD SSSS C    e.g. 199123405678
 *   old (9 digits + V/X)  YY DDD SSS C + V   e.g. 912345678V
 *     YYYY / YY = birth year, DDD = day of the year (+500 for women),
 *     the rest  = serial number and check digit.
 *
 * We always STORE the 12-digit form, so one person can never have two
 * rows (one with the old and one with the new number). Old converts as:
 *   19 + first 2 digits + next 3 digits + 0 + last 4 digits
 *   912345678V  ->  19 91 234 0 5678  ->  199123405678
 *
 * What we check: the format, the year (1900 to this year) and the day
 * number (001-366 for men, 501-866 for women). That is ALL we can check:
 * whether the card is real cannot be verified online, so the pharmacist
 * looks at the physical card (documented limitation).
 *
 *   Nic::normalize(' 912345678v ')  -> '199123405678'
 *   Nic::normalize('91234 5678V')   -> null   (space inside)
 *   Nic::error('912345678')         -> 'Enter a 12-digit NIC, or 9 digits followed by V or X.'
 *   Nic::mask('199123405678')       -> '********5678'
 */
class Nic
{
    /** Day numbers: men 1-366, women the same + 500 (501-866). */
    private const MALE_FIRST_DAY   = 1;
    private const MALE_LAST_DAY    = 366;
    private const FEMALE_FIRST_DAY = 501;
    private const FEMALE_LAST_DAY  = 866;

    /** The earliest birth year we accept. */
    private const FIRST_YEAR = 1900;

    /**
     * The NIC as 12 digits, ready to save or to look up, or null when it
     * is not a valid NIC. Use this before EVERY save or search, so the
     * database only ever holds the one 12-digit form.
     */
    public static function normalize(string $input): ?string
    {
        // One set of rules: if error() finds a problem, it is not a NIC.
        if (self::error($input) !== null) {
            return null;
        }

        return self::toTwelveDigits(self::clean($input));
    }

    /**
     * A short reason why the input is not a valid NIC (the FIRST problem
     * found), or null when it is valid. For forms such as the Pharmacist's
     * Customers page. The LOGIN page never shows it: a login failure always
     * says only "Invalid NIC or password." (D8), so the page does not help
     * anyone guess which part was wrong.
     */
    public static function error(string $input): ?string
    {
        $nic = self::clean($input);

        if ($nic === '') {
            return 'Enter the NIC number.';
        }

        // 12 digits, OR 9 digits followed by V or X. Nothing else.
        // The D at the end makes $ mean "the very end" (no hidden newline).
        if (!preg_match('/^([0-9]{12}|[0-9]{9}[VX])$/D', $nic)) {
            return 'Enter a 12-digit NIC, or 9 digits followed by V or X.';
        }

        $twelve = self::toTwelveDigits($nic);
        $year   = (int) substr($twelve, 0, 4);   // digits 1-4
        $day    = (int) substr($twelve, 4, 3);   // digits 5-7

        if ($year < self::FIRST_YEAR || $year > (int) date('Y')) {
            return 'The birth year in this NIC is not possible.';
        }

        $isMaleDay   = $day >= self::MALE_FIRST_DAY && $day <= self::MALE_LAST_DAY;
        $isFemaleDay = $day >= self::FEMALE_FIRST_DAY && $day <= self::FEMALE_LAST_DAY;

        // 000, 367-500 and 867-999 are neither.
        if (!$isMaleDay && !$isFemaleDay) {
            return 'The day number in this NIC is not possible.';
        }

        return null;
    }

    /**
     * Only the last 4 digits, for lists and screens where the full number
     * is not needed (D11): '199123405678' -> '********5678'.
     */
    public static function mask(string $nic): string
    {
        $hidden = max(0, strlen($nic) - 4);

        return str_repeat('*', $hidden) . substr($nic, $hidden);
    }

    /* ------------------------------------------------------------------ */

    /**
     * Remove spaces at the START and END only, and make v/x capital.
     * A space INSIDE the number is kept on purpose, so the format check
     * rejects it: we never guess what a broken number was meant to be.
     */
    private static function clean(string $input): string
    {
        return strtoupper(trim($input));
    }

    /**
     * Old 9 digits + V/X -> new 12 digits. A 12-digit number is returned
     * as it is. Only call this on input that passed the format check.
     *   912345678V: '19' . '91' . '234' . '0' . '5678' = '199123405678'
     */
    private static function toTwelveDigits(string $nic): string
    {
        if (strlen($nic) === 12) {
            return $nic;
        }

        return '19'
            . substr($nic, 0, 2)    // year:   91
            . substr($nic, 2, 3)    // day:    234
            . '0'                   // the new format has one more serial digit
            . substr($nic, 5, 4);   // serial and check digit: 5678 (V/X dropped)
    }
}
