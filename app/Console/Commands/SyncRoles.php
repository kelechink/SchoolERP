<?php

namespace App\Console\Commands;

use App\Models\Department;
use App\Models\School;
use App\Services\SchoolProvisioner;
use App\Support\Tenancy\CurrentSchool;
use App\Support\Tours;
use Illuminate\Console\Command;

class SyncRoles extends Command
{
    protected $signature = 'figureedu:sync-roles';

    protected $description = 'Create missing default roles and apply the current role permissions to every school';

    public function handle(SchoolProvisioner $provisioner): int
    {
        School::query()->each(function (School $school) use ($provisioner) {
            $provisioner->createDefaultRoles($school);
            app(CurrentSchool::class)->run($school, fn () => Department::createDefaults());
            $this->line("Synced roles and default departments for {$school->name}");
        });
        Tours::seedDefaults();
        $this->line('Default guided tours in place.');

        return self::SUCCESS;
    }
}
