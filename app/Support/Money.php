<?php

namespace App\Support;

/** Naira amounts are stored as integer kobo everywhere. */
class Money
{
    public static function format(int|float|null $kobo): string
    {
        return '₦'.number_format(((int) $kobo) / 100, 2);
    }

    /** "150,000" or "150000.50" (naira) to kobo. */
    public static function toKobo(string|int|float|null $naira): int
    {
        $clean = preg_replace('/[^0-9.]/', '', (string) $naira);

        return (int) round(((float) $clean) * 100);
    }

    public static function naira(int $kobo): string
    {
        return rtrim(rtrim(number_format($kobo / 100, 2, '.', ''), '0'), '.');
    }
}
