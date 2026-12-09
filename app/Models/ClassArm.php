<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClassArm extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $table = 'class_arms';

    protected $fillable = ['school_class_id', 'name', 'class_teacher_id', 'capacity'];

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
        ];
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    public function classTeacher(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'class_teacher_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function teacherAssignments(): HasMany
    {
        return $this->hasMany(TeacherAssignment::class);
    }

    /** Students enrolled in this arm for a session (default: current). */
    public function students(?AcademicSession $session = null): BelongsToMany
    {
        $session ??= AcademicSession::current();

        return $this->belongsToMany(Student::class, 'enrollments')
            ->wherePivot('academic_session_id', $session?->id)
            ->where('students.status', 'active')
            ->orderBy('last_name')->orderBy('first_name');
    }

    public function label(): string
    {
        return $this->schoolClass->name.' '.$this->name;
    }
}
