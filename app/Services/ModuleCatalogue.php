<?php

namespace App\Services;

class ModuleCatalogue
{
    /** @return list<string> modules included in a plan (add-ons excluded). */
    public static function forPlan(string $plan): array
    {
        $order = config('figureedu.plan_order');
        $rank = array_search($plan, $order, true);

        if ($rank === false) {
            throw new \InvalidArgumentException("Unknown plan [$plan].");
        }

        return collect(config('figureedu.modules'))
            ->filter(function (array $module) use ($order, $rank) {
                $moduleRank = array_search($module['plan'], $order, true);

                return $moduleRank !== false && $moduleRank <= $rank;
            })
            ->keys()
            ->values()
            ->all();
    }
}
