<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BusStop extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $fillable = ['bus_route_id', 'name', 'latitude', 'longitude', 'morning_time', 'afternoon_time', 'sort'];

    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float', 'sort' => 'integer'];
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(BusRoute::class, 'bus_route_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(BusAssignment::class);
    }
}
