<?php

namespace App\Console\Commands;

use App\Services\Messaging\Messenger;
use App\Services\Platform\PlatformBilling;
use Illuminate\Console\Command;

class PlatformBillingRun extends Command
{
    protected $signature = 'figureedu:platform-billing';

    protected $description = 'Remind schools about FigureEdu invoices and set long-overdue schools to read-only';

    public function handle(PlatformBilling $billing, Messenger $messenger): int
    {
        [$readOnly, $reminded] = $billing->enforce($messenger);
        $this->info("{$reminded} reminders sent, {$readOnly} schools set to read-only.");

        return self::SUCCESS;
    }
}
