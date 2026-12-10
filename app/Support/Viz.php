<?php

namespace App\Support;

/** Small helpers for the dashboard charts: tidy axis maxima and short figures. */
class Viz
{
    /** A round number at or above $max, and its tick step (3-5 gridlines). @return array{0: float, 1: float} */
    public static function scale(float $max, int $ticks = 4): array
    {
        if ($max <= 0) {
            return [1.0, 0.25];
        }
        $raw = $max / $ticks;
        $mag = 10 ** floor(log10($raw));
        foreach ([1, 2, 2.5, 5, 10] as $m) {
            if ($m * $mag >= $raw) {
                $step = $m * $mag;
                break;
            }
        }

        return [$step * $ticks, $step];
    }

    /** ₦1.2m, ₦450k, ₦900: kobo in, short naira out. */
    public static function naira(int|float $kobo): string
    {
        $n = $kobo / 100;

        return '₦'.self::short($n);
    }

    public static function short(int|float $n): string
    {
        $abs = abs($n);

        return match (true) {
            $abs >= 1_000_000_000 => rtrim(rtrim(number_format($n / 1_000_000_000, 1), '0'), '.').'bn',
            $abs >= 1_000_000 => rtrim(rtrim(number_format($n / 1_000_000, 1), '0'), '.').'m',
            $abs >= 1_000 => rtrim(rtrim(number_format($n / 1_000, 1), '0'), '.').'k',
            default => number_format($n),
        };
    }

    /** Every nth label shown so the axis never crowds (about 7 labels). */
    public static function labelEvery(int $count, int $target = 7): int
    {
        return max(1, (int) ceil($count / $target));
    }
}
