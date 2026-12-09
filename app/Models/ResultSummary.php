<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResultSummary extends Model
{
    use BelongsToSchool;

    protected $fillable = ['term_id', 'class_arm_id', 'student_id', 'total', 'average', 'subjects_count', 'position', 'out_of', 'verify_code'];

    protected function casts(): array
    {
        return [
            'total' => 'decimal:2',
            'average' => 'decimal:2',
            'position' => 'integer',
            'out_of' => 'integer',
            'subjects_count' => 'integer',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function classArm(): BelongsTo
    {
        return $this->belongsTo(ClassArm::class);
    }
}
