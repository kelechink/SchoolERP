<?php

namespace App\Support\Tenancy;

use App\Models\School;

/**
 * Holds the school resolved for the current request (or job). Bound as a
 * singleton; everything tenant-aware reads the school from here.
 */
class CurrentSchool
{
    private ?School $school = null;

    private bool $platform = false;

    public function set(?School $school): void
    {
        $this->school = $school;
        $this->platform = false;

        if (function_exists('setPermissionsTeamId')) {
            setPermissionsTeamId($school?->id);
        }
    }

    public function get(): ?School
    {
        return $this->school;
    }

    public function id(): ?int
    {
        return $this->school?->id;
    }

    public function check(): bool
    {
        return $this->school !== null;
    }

    /** Mark the request as the platform (Figuraid back office) area. */
    public function markPlatform(): void
    {
        $this->set(null);
        $this->platform = true;
    }

    public function isPlatform(): bool
    {
        return $this->platform;
    }

    public function forget(): void
    {
        $this->set(null);
    }

    /**
     * Run a callback as a given school, restoring the previous context after.
     * Use this in queued jobs and console commands.
     */
    public function run(School $school, callable $callback): mixed
    {
        $previous = $this->school;
        $previousPlatform = $this->platform;
        $this->set($school);

        try {
            return $callback($school);
        } finally {
            $this->set($previous);
            $this->platform = $previousPlatform;
        }
    }
}
