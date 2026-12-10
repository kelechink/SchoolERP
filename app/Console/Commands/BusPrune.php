<?php

namespace App\Console\Commands;

use App\Services\Transport\BusTracker;
use Illuminate\Console\Command;

class BusPrune extends Command
{
    protected $signature = 'figureedu:bus-prune';

    protected $description = 'Delete bus trip history (locations, boarding records) older than 30 days';

    public function handle(BusTracker $tracker): int
    {
        $this->line($tracker->prune().' old trip(s) removed');

        return self::SUCCESS;
    }
}
