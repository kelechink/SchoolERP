<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\Cbt\WeeklyPractice;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\URL;

/**
 * Friday: draft practice quizzes from this week's approved lesson notes.
 * Monday (--report): send families last week's practice scores.
 */
class PracticeWeekly extends Command
{
    protected $signature = 'figureedu:practice {--report : Send last week\'s practice summaries instead} {--school= : Only this school (slug)}';

    protected $description = 'Weekly AI practice quizzes from lesson notes, and the weekly practice report to parents';

    public function handle(CurrentSchool $current): int
    {
        $schools = School::where('status', School::STATUS_ACTIVE)->when($this->option('school'), fn ($q, $slug) => $q->where('slug', $slug))->get();
        $thisWeek = CarbonImmutable::now(config('figureedu.timezone'))->startOfWeek();

        foreach ($schools as $school) {
            if (! $school->hasModule('cbt')) {
                continue;
            }
            $current->run($school, function () use ($school, $thisWeek) {
                URL::forceRootUrl((parse_url(config('app.url'), PHP_URL_SCHEME) ?: 'https').'://'.$school->platformHost());
                try {
                    $practice = app(WeeklyPractice::class);
                    if ($this->option('report')) {
                        $this->line("{$school->name}: ".$practice->reportWeek($thisWeek->subWeek()).' family report(s) sent');

                        return;
                    }
                    $result = $practice->runWeek($thisWeek);
                    $this->line("{$school->name}: {$result['made']} practice quiz(zes) drafted");
                    foreach ($result['errors'] as $error) {
                        $this->warn("  {$error}");
                    }
                } finally {
                    URL::forceRootUrl(null);
                }
            });
        }

        return self::SUCCESS;
    }
}
