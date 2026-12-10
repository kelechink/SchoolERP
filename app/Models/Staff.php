<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Staff extends Model
{
    use BelongsToSchool, HasFactory, HasPublicUlid, LogsActivity, SoftDeletes;

    protected $table = 'staff';

    public const EMPLOYMENT_TYPES = ['full_time' => 'Full time', 'part_time' => 'Part time', 'contract' => 'Contract', 'volunteer' => 'Volunteer'];

    protected $fillable = [
        'staff_no', 'title', 'first_name', 'last_name', 'other_names', 'gender', 'phone', 'email',
        'job_title', 'department_id', 'employment_type', 'started_on', 'qualifications', 'trcn_number',
        'photo_path', 'status', 'exited_on',
    ];

    protected function casts(): array
    {
        return ['started_on' => 'date', 'exited_on' => 'date'];
    }

    protected function phone(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => $value ? (Phone::normalize($value) ?? $value) : null);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** Departments this person heads. */
    public function headOf(): HasMany
    {
        return $this->hasMany(Department::class, 'head_staff_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TeacherAssignment::class);
    }

    public function classArms(): HasMany
    {
        return $this->hasMany(ClassArm::class, 'class_teacher_id');
    }

    public function pay(): HasOne
    {
        return $this->hasOne(StaffPay::class);
    }

    public function loans(): HasMany
    {
        return $this->hasMany(StaffLoan::class);
    }

    public function fullName(): string
    {
        return trim(($this->title ? $this->title.' ' : '').$this->first_name.' '.$this->last_name);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['staff_no', 'first_name', 'last_name', 'job_title', 'department_id', 'status', 'exited_on'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
