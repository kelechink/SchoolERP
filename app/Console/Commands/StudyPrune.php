<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\Study\StudyHelper;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Console\Command;

/** Nightly: delete study helper chats older than each school's keep period (flagged ones stay). */
class StudyPrune extends Command
{
    protected $signature = 'figureedu:study-prune';

    protected $description = 'Delete old AI study helper chats';

    public function handle(CurrentSchool $current): int
    {
        foreach (School::all() as $school) {
            $deleted = $current->run($school, fn () => app(StudyHelper::class)->prune());
            if ($deleted) {
                $this->line("{$school->name}: {$deleted} old chats deleted");
            }
        }

        return self::SUCCESS;
    }
}
