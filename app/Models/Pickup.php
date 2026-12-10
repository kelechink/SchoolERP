<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pickup extends Model
{
    use BelongsToSchool;

    protected $fillable = ['store_order_id', 'user_id', 'items', 'client_id', 'collected_at'];

    protected function casts(): array
    {
        return ['items' => 'array', 'collected_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
