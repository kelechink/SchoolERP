<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\Inventory\SchoolStore;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Console\Command;

class StoreHolds extends Command
{
    protected $signature = 'figureedu:store-holds {--school= : Only this school (slug)}';

    protected $description = 'Release stock held for store orders that were not paid in time';

    public function handle(CurrentSchool $current): int
    {
        $schools = School::where('status', School::STATUS_ACTIVE)->when($this->option('school'), fn ($q, $slug) => $q->where('slug', $slug))->get()
            ->filter(fn (School $s) => $s->hasModule('inventory'));
        foreach ($schools as $school) {
            $n = $current->run($school, fn () => app(SchoolStore::class)->expireHolds());
            $n && $this->line("{$school->name}: {$n} unpaid order(s) released");
        }

        return self::SUCCESS;
    }
}
