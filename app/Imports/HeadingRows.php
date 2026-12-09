<?php

namespace App\Imports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/** Reads a sheet as rows keyed by their (snake_cased) heading. */
class HeadingRows implements ToCollection, WithHeadingRow
{
    public function collection(Collection $rows): void {}
}
