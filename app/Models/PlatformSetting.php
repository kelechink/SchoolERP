<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A platform-wide setting (not school data), e.g. the plans catalogue. */
class PlatformSetting extends Model
{
    protected $fillable = ['key', 'value', 'updated_by'];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }
}
