<?php

namespace App\Console\Commands;

use App\Services\Transport\BusTracker;
use Illuminate\Console\Command;

class BusStale extends Command
{
    protected $signature = 'figureedu:bus-stale';

    protected $description = 'Tell transport staff about running bus trips that have stopped sending their location';

    public function handle(BusTracker $tracker): int
    {
        $n = $tracker->staleCheck();
        $n && $this->line("{$n} alert(s) sent");

        return self::SUCCESS;
    }
}
