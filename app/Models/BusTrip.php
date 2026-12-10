<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BusTrip extends Model
{
    use BelongsToSchool, HasPublicUlid;

    public const KINDS = ['morning' => 'Morning (to school)', 'afternoon' => 'Afternoon (home)'];

    /** A position older than this is never shown to parents. */
    public const STALE_MINUTES = 5;

    protected $fillable = ['bus_id', 'bus_route_id', 'kind', 'status', 'started_by', 'started_at', 'ended_at',
        'last_latitude', 'last_longitude', 'last_located_at', 'stale_alerted_at', 'approached_stops'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'ended_at' => 'datetime', 'last_located_at' => 'datetime', 'stale_alerted_at' => 'datetime',
            'last_latitude' => 'float', 'last_longitude' => 'float', 'approached_stops' => 'array'];
    }

    public function bus(): BelongsTo
    {
        return $this->belongsTo(Bus::class);
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(BusRoute::class, 'bus_route_id');
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function locations(): HasMany
    {
        return $this->hasMany(BusLocation::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(BusTripEvent::class);
    }

    public function isRunning(): bool
    {
        return $this->status === 'running';
    }

    /** No fresh position: running but silent for more than five minutes (or never located). */
    public function isStale(): bool
    {
        $since = $this->last_located_at ?? $this->started_at;

        return $this->isRunning() && $since->lt(now()->subMinutes(self::STALE_MINUTES));
    }

    /** The position to show, or null when there is none fresh enough. */
    public function position(): ?array
    {
        if (! $this->isRunning() || ! $this->last_located_at || $this->isStale()) {
            return null;
        }

        return ['lat' => $this->last_latitude, 'lng' => $this->last_longitude, 'at' => $this->last_located_at->toIso8601String()];
    }
}
