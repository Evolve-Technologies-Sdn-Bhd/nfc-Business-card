<?php

namespace App\Support;

/**
 * Phone / WhatsApp number checks shared by profile validation.
 *
 * Numbers are stored as the owner typed them (spaces and dashes are fine);
 * the public profile builds wa.me / tel: links from the digits. WhatsApp
 * needs the international form, so a local number with a leading 0 is read
 * as a Malaysian number (+60), the platform's home market.
 */
class PhoneNumber
{
    public const DEFAULT_COUNTRY_CODE = '60';

    /** Characters a phone number may contain, and the digit count E.164 allows. */
    public static function isPlausible(?string $value): bool
    {
        $value = trim((string) $value);
        if ($value === '') {
            return true;
        }
        if (!preg_match('/^\+?[0-9\s\-().]+$/', $value)) {
            return false;
        }
        $digits = preg_replace('/\D/', '', $value);

        return strlen($digits) >= 7 && strlen($digits) <= 15;
    }

    /**
     * Digits for https://wa.me/{digits}, or null when the number cannot be a
     * valid international WhatsApp number.
     */
    public static function toWhatsAppDigits(?string $value, string $defaultCountry = self::DEFAULT_COUNTRY_CODE): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || !self::isPlausible($value)) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $value);

        if (str_starts_with($value, '+')) {
            // already international
        } elseif (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = $defaultCountry . substr($digits, 1);
        }

        return (strlen($digits) >= 8 && strlen($digits) <= 15 && $digits[0] !== '0') ? $digits : null;
    }
}
