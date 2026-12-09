<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class MessageOptOut extends Model
{
    use BelongsToSchool;

    protected $fillable = ['phone', 'reason'];

    protected function casts(): array
    {
        return [];
    }
}
