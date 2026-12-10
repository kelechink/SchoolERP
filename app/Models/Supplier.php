<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $fillable = ['name', 'phone', 'email', 'notes'];

    public function deliveries(): HasMany
    {
        return $this->hasMany(StockDelivery::class);
    }
}
