<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusAssignment extends Model
{
    use BelongsToSchool;

    protected $fillable = ['student_id', 'bus_route_id', 'bus_stop_id', 'morning', 'afternoon'];

    protected function casts(): array
    {
        return ['morning' => 'boolean', 'afternoon' => 'boolean'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(BusRoute::class, 'bus_route_id');
    }

    public function stop(): BelongsTo
    {
        return $this->belongsTo(BusStop::class, 'bus_stop_id');
    }
}
