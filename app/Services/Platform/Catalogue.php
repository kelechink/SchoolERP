<?php

namespace App\Services\Platform;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * The plans and add-ons catalogue: plan names and prices, which plan each
 * module belongs to, add-on prices, the founding-school discount, messaging
 * and AI allowances, and what each unit costs Figuraid. Defaults live in
 * config/figureedu.php; the back office saves overrides here, and they are
 * applied to config at boot so billing and provisioning read one place.
 */
class Catalogue
{
    public const KEY = 'catalogue';

    private const CACHE = 'platform.catalogue';

    /** Apply saved overrides on top of config. */
    public static function load(): void
    {
        try {
            $saved = Cache::rememberForever(self::CACHE, fn () => Schema::hasTable('platform_settings')
                ? (PlatformSetting::where('key', self::KEY)->value('value') ?? []) : []);
        } catch (\Throwable) {
            return; // no database yet (fresh install, some console commands)
        }
        if (! $saved) {
            return;
        }

        foreach ($saved['plans'] ?? [] as $key => $plan) {
            if (config()->has("figureedu.plans.$key")) {
                config(["figureedu.plans.$key.name" => $plan['name'], "figureedu.plans.$key.price_per_student_kobo" => (int) $plan['price_per_student_kobo']]);
            }
        }
        foreach ($saved['modules'] ?? [] as $module => $tier) {
            if (config()->has("figureedu.modules.$module")) {
                config(["figureedu.modules.$module.plan" => $tier]);
            }
        }
        isset($saved['founding_discount_percent']) && config(['figureedu.billing.founding_discount_percent' => (int) $saved['founding_discount_percent']]);
        isset($saved['bus_per_term_kobo']) && config(['figureedu.billing.bus_per_term_kobo' => (int) $saved['bus_per_term_kobo']]);
        isset($saved['usage']) && config(['figureedu.usage' => array_replace_recursive(config('figureedu.usage', []), $saved['usage'])]);
    }

    /** The catalogue as the back office edits it (config, with overrides applied). */
    public static function current(): array
    {
        return [
            'plans' => collect(config('figureedu.plans'))->map(fn ($p) => ['name' => $p['name'], 'price_per_student_kobo' => (int) $p['price_per_student_kobo']])->all(),
            'modules' => collect(config('figureedu.modules'))->map(fn ($m) => $m['plan'])->all(),
            'founding_discount_percent' => (int) config('figureedu.billing.founding_discount_percent'),
            'bus_per_term_kobo' => (int) config('figureedu.billing.bus_per_term_kobo'),
            'usage' => config('figureedu.usage'),
        ];
    }

    public static function save(array $catalogue, ?int $userId = null): void
    {
        PlatformSetting::updateOrCreate(['key' => self::KEY], ['value' => $catalogue, 'updated_by' => $userId]);
        Cache::forget(self::CACHE);
        self::load();
    }
}
