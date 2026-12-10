<?php

namespace App\Support;

/** Turns token counts into naira (kobo) from the price list in config/services.php. Free providers cost 0. */
class AiCost
{
    public static function kobo(?string $model, int $input, int $output): int
    {
        $model = (string) $model;
        $prices = (array) config('services.ai.prices');
        // Answers may name a dated version of the model, e.g. claude-haiku-5-5-20261001.
        $price = $prices[$model] ?? collect($prices)->first(fn ($p, $name) => str_starts_with($model, $name));
        if (! $price) {
            return 0;
        }
        $dollars = ($input * $price[0] + $output * $price[1]) / 1_000_000;

        return (int) ceil(round($dollars * (float) config('services.ai.naira_per_dollar') * 100, 6));
    }
}
