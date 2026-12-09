<?php

namespace App\Services\People;

use App\Models\Staff;
use App\Models\Student;
use App\Support\Tenancy\CurrentSchool;

class NumberGenerator
{
    public function __construct(private CurrentSchool $current) {}

    /** e.g. DEM/2026/0042: prefix, year of admission, running number. */
    public function admissionNo(?int $year = null): string
    {
        $school = $this->current->get();
        $prefix = $school->setting('admission_prefix')
            ?: strtoupper(substr(preg_replace('/[^a-z0-9]/i', '', $school->slug), 0, 3));
        $year ??= (int) now()->year;
        $stem = "{$prefix}/{$year}/";

        $last = Student::withTrashed()->where('admission_no', 'like', $stem.'%')
            ->pluck('admission_no')
            ->map(fn ($no) => (int) substr($no, strlen($stem)))
            ->max() ?? 0;

        return $stem.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }

    public function staffNo(): string
    {
        $prefix = $this->current->get()->setting('staff_prefix', 'STF').'/';

        $last = Staff::withTrashed()->where('staff_no', 'like', $prefix.'%')
            ->pluck('staff_no')
            ->map(fn ($no) => (int) substr($no, strlen($prefix)))
            ->max() ?? 0;

        return $prefix.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }
}
