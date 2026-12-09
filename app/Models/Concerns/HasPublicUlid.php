<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

/**
 * Records keep an integer primary key for joins, but URLs only ever expose a
 * ULID so ids cannot be guessed or enumerated.
 */
trait HasPublicUlid
{
    public static function bootHasPublicUlid(): void
    {
        static::creating(function ($model) {
            if (empty($model->ulid)) {
                $model->ulid = (string) Str::ulid();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }
}
