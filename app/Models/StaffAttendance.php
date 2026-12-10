<?php

namespace App\Models;

use App\Casts\PlainDate;
use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffAttendance extends Model
{
    use BelongsToSchool;

    protected $table = 'staff_attendance';

    protected $fillable = ['staff_id', 'date', 'clock_in', 'clock_out', 'status', 'recorded_by'];

    protected function casts(): array
    {
        return ['date' => PlainDate::class];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }
}
