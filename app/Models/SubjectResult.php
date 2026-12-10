<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubjectResult extends Model
{
    use BelongsToSchool;

    protected $fillable = ['term_id', 'class_arm_id', 'subject_id', 'student_id', 'total', 'grade', 'remark', 'position', 'class_average', 'class_highest', 'class_lowest'];

    protected function casts(): array
    {
        return [
            'total' => 'decimal:2',
            'class_average' => 'decimal:2',
            'class_highest' => 'decimal:2',
            'class_lowest' => 'decimal:2',
            'position' => 'integer',
        ];
    }

    public function classArm(): BelongsTo
    {
        return $this->belongsTo(ClassArm::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
