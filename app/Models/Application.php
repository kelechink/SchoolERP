<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

/** An online admission application, from form to admitted student. */
class Application extends Model
{
    use BelongsToSchool, HasPublicUlid;

    public const STATUSES = [
        'pending_fee' => 'Form fee not paid',
        'new' => 'New',
        'test_scheduled' => 'Test or interview booked',
        'offered' => 'Offer made',
        'admitted' => 'Admitted',
        'rejected' => 'Not offered',
        'withdrawn' => 'Withdrawn',
    ];

    /** Still being worked on. */
    public const OPEN = ['pending_fee', 'new', 'test_scheduled', 'offered'];

    protected $fillable = [
        'number', 'status', 'first_name', 'last_name', 'other_names', 'gender', 'date_of_birth', 'school_class_id', 'previous_school',
        'parent_name', 'parent_phone', 'parent_email', 'relationship', 'address', 'medical_notes', 'applicant_notes', 'documents', 'consent_at',
        'fee_kobo', 'fee_reference', 'fee_method', 'fee_paid_at', 'test_at', 'test_venue', 'test_score', 'assessment_notes',
        'offer_class_arm_id', 'offer_expires_on', 'decision_note', 'decided_by', 'decided_at', 'accepted_at', 'student_id',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date', 'documents' => 'array', 'consent_at' => 'datetime', 'fee_paid_at' => 'datetime',
            'test_at' => 'datetime', 'offer_expires_on' => 'date', 'decided_at' => 'datetime', 'accepted_at' => 'datetime',
        ];
    }

    protected function parentPhone(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => $value ? (Phone::normalize($value) ?? $value) : null);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    public function offerArm(): BelongsTo
    {
        return $this->belongsTo(ClassArm::class, 'offer_class_arm_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    /** The applicant's private tracking page (no login). */
    public function trackingUrl(): string
    {
        return URL::signedRoute('apply.status', ['application' => $this]);
    }

    public function ageOn(?\DateTimeInterface $date = null): int
    {
        return (int) $this->date_of_birth->diffInYears($date ?? now());
    }
}
