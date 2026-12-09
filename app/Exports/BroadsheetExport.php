<?php

namespace App\Exports;

use App\Http\Controllers\Results\BroadsheetController;
use App\Models\ClassArm;
use App\Models\Term;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

class BroadsheetExport implements FromArray, ShouldAutoSize, WithHeadings
{
    private array $sheet;

    public function __construct(private Term $term, private ClassArm $arm)
    {
        $this->sheet = BroadsheetController::sheet($term, $arm);
    }

    public function headings(): array
    {
        return array_merge(['Admission no.', 'Name'], $this->sheet['subjects']->pluck('name')->all(), ['Total', 'Average', 'Position']);
    }

    public function array(): array
    {
        return $this->sheet['summaries']->map(fn ($s) => array_merge(
            [$s->student->admission_no, $s->student->fullName()],
            $this->sheet['subjects']->map(fn ($sub) => optional($this->sheet['cells'][$s->student_id.'|'.$sub->id] ?? null)->total)->all(),
            [(float) $s->total, (float) $s->average, $s->position],
        ))->all();
    }
}
