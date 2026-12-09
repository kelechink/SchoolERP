<?php

namespace App\Services\Fees;

use Illuminate\Database\Eloquent\Model;

/** PREFIX/YEAR/00001 numbers, unique per school (the unique index guards races). */
class Sequence
{
    /** @param class-string<Model> $model */
    public static function next(string $model, string $column, string $prefix): string
    {
        $stem = $prefix.'/'.now()->year.'/';
        $last = $model::where($column, 'like', $stem.'%')->orderByDesc($column)->lockForUpdate()->value($column);
        $n = $last ? ((int) substr($last, strlen($stem))) + 1 : 1;

        return $stem.str_pad((string) $n, 5, '0', STR_PAD_LEFT);
    }
}
