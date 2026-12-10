<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\Insights\WeeklyInsights;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Console\Command;

/** Monday morning: this week's AI insight for every school with the module. */
class InsightsWeekly extends Command
{
    protected $signature = 'figureedu:insights {--school= : Only this school (slug)}';

    protected $description = 'Weekly AI insights: students at risk and weak subjects';

    public function handle(CurrentSchool $current): int
    {
        $schools = School::where('status', School::STATUS_ACTIVE)->when($this->option('school'), fn ($q, $slug) => $q->where('slug', $slug))->get();

        foreach ($schools as $school) {
            if (! $school->hasModule('ai_insights')) {
                continue;
            }
            $current->run($school, function () use ($school) {
                try {
                    $report = app(WeeklyInsights::class)->run();
                    $this->line("{$school->name}: ".($report ? $report->data['at_risk_total'].' at risk, '.count($report->data['weak_subjects']).' weak class subjects' : 'no current term'));
                } catch (\Throwable $e) {
                    report($e);
                    $this->error("{$school->name}: {$e->getMessage()}");
                }
            });
        }

        return self::SUCCESS;
    }
}
