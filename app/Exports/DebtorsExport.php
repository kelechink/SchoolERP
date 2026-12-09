<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

class DebtorsExport implements FromArray, ShouldAutoSize, WithHeadings
{
    public function __construct(private Collection $rows) {}

    public function headings(): array
    {
        return ['Admission no.', 'Name', 'Class', 'Balance (₦)', 'Overdue instalments (₦)', 'Parent', 'Phone'];
    }

    public function array(): array
    {
        return $this->rows->map(function ($r) {
            $g = $r['student']->guardians->first();

            return [$r['student']->admission_no, $r['student']->fullName(), $r['arm'], $r['balance'] / 100, $r['overdue'] / 100, $g?->name, $g?->phone];
        })->all();
    }
}
