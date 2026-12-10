<?php

namespace App\Models;

use App\Casts\PlainDate;
use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceRecord extends Model
{
    use BelongsToSchool;

    public const STATUSES = ['present' => 'Present', 'absent' => 'Absent', 'late' => 'Late', 'excused' => 'Excused'];

    protected $fillable = ['student_id', 'class_arm_id', 'term_id', 'date', 'status', 'note', 'marked_by', 'alert_sent_at'];

    protected function casts(): array
    {
        return ['date' => PlainDate::class, 'alert_sent_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function classArm(): BelongsTo
    {
        return $this->belongsTo(ClassArm::class);
    }
}
