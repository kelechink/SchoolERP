<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An early-years descriptive observation for one student, subject and term. */
class Observation extends Model
{
    use BelongsToSchool;

    protected $fillable = ['term_id', 'class_arm_id', 'student_id', 'subject_id', 'descriptor', 'note', 'recorded_by'];

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
