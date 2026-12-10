<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Student extends Model
{
    use BelongsToSchool, HasFactory, HasPublicUlid, LogsActivity, SoftDeletes;

    public const STATUSES = ['active', 'withdrawn', 'transferred', 'graduated'];

    protected $attributes = ['opening_balance_kobo' => 0, 'opening_balance_note' => null, 'study_consent_at' => null, 'study_consent_guardian_id' => null, 'study_consent_version' => null];

    protected $fillable = [
        'admission_no', 'first_name', 'middle_name', 'last_name', 'gender', 'date_of_birth',
        'nin', 'nlin', 'medical_notes', 'address', 'previous_school', 'photo_path', 'status',
        'admitted_on', 'left_on', 'left_reason', 'study_consent_at', 'study_consent_guardian_id', 'study_consent_version',
    ];

    protected $hidden = ['nin', 'nlin', 'medical_notes', 'practice_pin'];

    /** The student's own PIN for weekly practice quizzes, made on first use. */
    public function practicePin(): string
    {
        if (! $this->practice_pin) {
            do {
                $pin = (string) random_int(10000000, 99999999);
            } while (self::where('practice_pin', $pin)->exists());
            $this->forceFill(['practice_pin' => $pin])->save();
        }

        return $this->practice_pin;
    }

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'admitted_on' => 'date',
            'left_on' => 'date',
            'study_consent_at' => 'datetime',
            // NDPA: identity numbers and medical notes are encrypted at rest.
            'nin' => 'encrypted',
            'nlin' => 'encrypted',
            'medical_notes' => 'encrypted',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function discounts(): BelongsToMany
    {
        return $this->belongsToMany(Discount::class)->withTimestamps();
    }

    public function optionalFees(): BelongsToMany
    {
        return $this->belongsToMany(FeeItem::class, 'optional_fee_student')->withTimestamps();
    }

    public function dedicatedAccount(): HasOne
    {
        return $this->hasOne(DedicatedAccount::class);
    }

    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class)
            ->withPivot(['relationship', 'is_primary', 'school_id'])
            ->withTimestamps();
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function currentEnrollment(): HasOne
    {
        return $this->hasOne(Enrollment::class)
            ->where('academic_session_id', AcademicSession::current()?->id);
    }

    /** Siblings: other students sharing any guardian. */
    public function siblings()
    {
        $guardianIds = $this->guardians()->pluck('guardians.id');

        return static::whereKeyNot($this->id)
            ->whereHas('guardians', fn ($q) => $q->whereIn('guardians.id', $guardianIds));
    }

    public function attachGuardian(Guardian $guardian, string $relationship = 'parent', bool $primary = false): void
    {
        $this->guardians()->syncWithoutDetaching([
            $guardian->id => ['relationship' => $relationship, 'is_primary' => $primary, 'school_id' => $this->school_id],
        ]);
    }

    /** Put the student in an arm for a session (keeps earlier sessions as history). */
    public function enrollIn(ClassArm $arm, ?AcademicSession $session = null): Enrollment
    {
        $session ??= AcademicSession::current();

        return Enrollment::updateOrCreate(
            ['student_id' => $this->id, 'academic_session_id' => $session->id],
            ['class_arm_id' => $arm->id, 'status' => 'active'],
        );
    }

    public function fullName(): string
    {
        return trim($this->last_name.' '.$this->first_name.' '.($this->middle_name ?? ''));
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeSearch($query, ?string $term)
    {
        if (! $term) {
            return $query;
        }

        return $query->where(fn ($q) => $q
            ->where('first_name', 'like', "%{$term}%")
            ->orWhere('last_name', 'like', "%{$term}%")
            ->orWhere('admission_no', 'like', "%{$term}%"));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['admission_no', 'first_name', 'middle_name', 'last_name', 'gender', 'date_of_birth', 'status', 'left_reason'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
