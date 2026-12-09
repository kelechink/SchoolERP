<?php

namespace App\Support;

/** Nigerian phone numbers, stored in E.164 (+234XXXXXXXXXX). */
class Phone
{
    public static function normalize(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone);

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '234') && strlen($digits) === 13) {
            return '+'.$digits;
        }

        if (str_starts_with($digits, '0') && strlen($digits) === 11) {
            return '+234'.substr($digits, 1);
        }

        if (strlen($digits) === 10 && in_array($digits[0], ['7', '8', '9'], true)) {
            return '+234'.$digits;
        }

        // International numbers outside Nigeria are kept if they look valid.
        if (str_starts_with(trim($phone), '+') && strlen($digits) >= 8 && strlen($digits) <= 15) {
            return '+'.$digits;
        }

        return null;
    }

    public static function isValid(?string $phone): bool
    {
        return self::normalize($phone) !== null;
    }

    /** 08031234567 style, for display. */
    public static function local(?string $phone): ?string
    {
        if ($phone && str_starts_with($phone, '+234')) {
            return '0'.substr($phone, 4);
        }

        return $phone;
    }
}
