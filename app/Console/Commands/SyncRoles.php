<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\SchoolProvisioner;
use Illuminate\Console\Command;

class SyncRoles extends Command
{
    protected $signature = 'figureedu:sync-roles';

    protected $description = 'Create missing default roles and apply the current role permissions to every school';

    public function handle(SchoolProvisioner $provisioner): int
    {
        School::query()->each(function (School $school) use ($provisioner) {
            $provisioner->createDefaultRoles($school);
            $this->line("Synced {$school->name}");
        });

        return self::SUCCESS;
    }
}
