<?php

namespace App\Console\Commands;

use App\Models\CbtAttempt;
use App\Models\School;
use App\Services\Cbt\CbtEngine;
use App\Support\Tenancy\CurrentSchool;
use App\Support\Tenancy\SchoolScope;
use Illuminate\Console\Command;

class CbtFinalise extends Command
{
    protected $signature = 'figureedu:cbt-finalise';

    protected $description = 'Submit CBT attempts whose time has run out (the student closed the page or lost power)';

    public function handle(CbtEngine $engine, CurrentSchool $current): int
    {
        $schools = CbtAttempt::withoutGlobalScope(SchoolScope::class)->whereNull('submitted_at')->whereNotNull('ends_at')
            ->where('ends_at', '<', now()->subSeconds(CbtEngine::GRACE_SECONDS))->distinct()->pluck('school_id');
        $n = 0;
        foreach (School::whereIn('id', $schools)->get() as $school) {
            $n += $current->run($school, fn () => $engine->finaliseOverdue());
        }
        $n && $this->line("{$n} attempt(s) submitted");

        return self::SUCCESS;
    }
}
