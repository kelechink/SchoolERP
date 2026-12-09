<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveRequest extends Model
{
    use BelongsToSchool, HasPublicUlid;

    public const TYPES = ['annual' => 'Annual', 'sick' => 'Sick', 'maternity' => 'Maternity', 'paternity' => 'Paternity', 'compassionate' => 'Compassionate', 'study' => 'Study', 'other' => 'Other'];

    public function days(): int
    {
        return $this->starts_on->diffInWeekdays($this->ends_on->copy()->addDay());
    }

    protected $fillable = ['staff_id', 'type', 'starts_on', 'ends_on', 'reason', 'status', 'decided_by', 'decided_at', 'decision_note'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'decided_at' => 'datetime'];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
