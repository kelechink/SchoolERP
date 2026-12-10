<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResultComment extends Model
{
    use BelongsToSchool;

    protected $fillable = ['term_id', 'student_id', 'class_teacher_comment', 'class_teacher_user_id', 'class_teacher_draft', 'principal_comment', 'principal_user_id', 'principal_draft', 'days_present', 'days_absent', 'days_late'];

    protected function casts(): array
    {
        return [
            'days_present' => 'integer',
            'days_absent' => 'integer',
            'days_late' => 'integer',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
