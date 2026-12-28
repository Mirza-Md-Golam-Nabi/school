<?php

namespace App\Support;

/**
 * One spelling for every RFID card number. Cards are printed with leading
 * zeros (0001120816) while devices store them without (1120816), so both are
 * brought to the device's form before saving or comparing.
 */
class CardNumber
{
    public const MAX_DIGITS = 20;

    /**
     * The number as devices store it, or null when there is none - devices
     * report "0" for a user without a card.
     */
    public static function normalize(mixed $value): ?string
    {
        if (is_float($value) && floor($value) === $value) {
            $value = number_format($value, 0, '', '');
        }

        if (! is_scalar($value)) {
            return null;
        }

        $number = ltrim(preg_replace('/\s+/u', '', BengaliNumber::toWestern((string) $value)), '0');

        return $number === '' ? null : $number;
    }

    /**
     * Whether a normalized number can be a card number.
     */
    public static function isValid(string $number): bool
    {
        return ctype_digit($number) && strlen($number) <= self::MAX_DIGITS;
    }
}
