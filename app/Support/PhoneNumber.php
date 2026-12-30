<?php

namespace App\Support;

/** Turns a number the way people write it into the form an SMS provider needs. */
final class PhoneNumber
{
    /** What we accept when someone types a number. */
    public const RULE = 'regex:/^\+?[0-9][0-9 ()\-]{5,20}$/';

    /**
     * "712 3456" becomes "+2207123456" in The Gambia. Null when it cannot be a
     * real number, so nobody pays for a message that goes nowhere.
     */
    public static function international(?string $phone, ?string $countryPrefix): ?string
    {
        $phone = trim((string) $phone);
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        $prefix = preg_replace('/\D+/', '', (string) $countryPrefix) ?? '';

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (! str_starts_with($phone, '+')) {
            $hasPrefix = $prefix !== '' && str_starts_with($digits, $prefix) && strlen($digits) >= strlen($prefix) + 7;
            // Local numbers are at most 10 digits; longer ones carry a country code.
            if (! $hasPrefix && strlen($digits) <= 10) {
                $digits = $prefix.$digits;
            }
        }

        return strlen($digits) >= 9 && strlen($digits) <= 15 ? '+'.$digits : null;
    }
}
