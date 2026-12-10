<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\Alerts\DailyAlerts as Alerts;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\URL;

class DailyAlerts extends Command
{
    protected $signature = 'figureedu:daily-alerts {--school= : Only this school (slug)}';

    protected $description = 'Morning nudges: bank payments waiting for approval, store items at reorder level';

    public function handle(CurrentSchool $current): int
    {
        $schools = School::where('status', School::STATUS_ACTIVE)->when($this->option('school'), fn ($q, $slug) => $q->where('slug', $slug))->get();
        foreach ($schools as $school) {
            $result = $current->run($school, function () use ($school) {
                URL::forceRootUrl((parse_url(config('app.url'), PHP_URL_SCHEME) ?: 'https').'://'.$school->platformHost());
                try {
                    return app(Alerts::class)->run();
                } finally {
                    URL::forceRootUrl(null);
                }
            });
            $this->line("{$school->name}: {$result['payments']} approver(s) told about payments, {$result['low_stock']} storekeeper(s) told about low stock");
        }

        return self::SUCCESS;
    }
}
