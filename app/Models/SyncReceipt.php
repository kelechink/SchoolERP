<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class SyncReceipt extends Model
{
    use BelongsToSchool;

    protected $fillable = ['user_id', 'client_id', 'kind', 'outcome', 'message'];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public const UPDATED_AT = null;
}
