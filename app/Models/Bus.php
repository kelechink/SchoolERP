<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bus extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $table = 'buses';

    protected $fillable = ['name', 'plate_number', 'capacity', 'bus_route_id', 'driver_id', 'escort_id', 'is_active'];

    protected function casts(): array
    {
        return ['capacity' => 'integer', 'is_active' => 'boolean'];
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(BusRoute::class, 'bus_route_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'driver_id');
    }

    public function escort(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'escort_id');
    }

    public function trips(): HasMany
    {
        return $this->hasMany(BusTrip::class);
    }

    public function runningTrip(): ?BusTrip
    {
        return $this->trips()->where('status', 'running')->latest('id')->first();
    }
}
