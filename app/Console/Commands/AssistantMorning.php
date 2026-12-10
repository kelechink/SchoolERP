<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\Assistant\MorningRun;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\URL;

class AssistantMorning extends Command
{
    protected $signature = 'figureedu:assistant-morning {--school= : Only this school (slug)}';

    protected $description = 'AI assistant morning run: refresh knowledge, promise-to-pay reminders, staff summary';

    public function handle(CurrentSchool $current): int
    {
        $schools = School::where('status', School::STATUS_ACTIVE)->when($this->option('school'), fn ($q, $slug) => $q->where('slug', $slug))->get();
        foreach ($schools as $school) {
            $result = $current->run($school, function () use ($school) {
                URL::forceRootUrl((parse_url(config('app.url'), PHP_URL_SCHEME) ?: 'https').'://'.$school->platformHost());
                try {
                    return app(MorningRun::class)->run();
                } finally {
                    URL::forceRootUrl(null);
                }
            });
            $this->line("{$school->name}: {$result['promises']} promise reminder(s)".($result['summary'] ? ', summary written' : ''));
        }

        return self::SUCCESS;
    }
}
