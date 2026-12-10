<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Enquiry extends Model
{
    use BelongsToSchool, HasPublicUlid;

    public const STAGES = [
        'new' => 'New', 'contacted' => 'Contacted', 'visited' => 'Visited',
        'applied' => 'Applied', 'enrolled' => 'Enrolled', 'lost' => 'Lost',
    ];

    /** Stages still being followed up. */
    public const OPEN = ['new', 'contacted', 'visited', 'applied'];

    public const SOURCES = [
        'walk_in' => 'Walk-in', 'phone' => 'Phone call', 'website' => 'Website form', 'referral' => 'Referral by a parent',
        'social' => 'Social media', 'event' => 'Open day or event', 'other' => 'Other',
    ];

    protected $fillable = ['parent_name', 'phone', 'email', 'child_name', 'children', 'school_class_id', 'source', 'stage', 'notes', 'lost_reason',
        'assigned_to', 'application_id', 'student_id', 'follow_ups_sent', 'next_follow_up_at', 'last_contacted_at', 'auto_follow_up', 'converted_at', 'created_by'];

    protected function casts(): array
    {
        return ['next_follow_up_at' => 'datetime', 'last_contacted_at' => 'datetime', 'converted_at' => 'datetime', 'auto_follow_up' => 'boolean'];
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(EnquiryActivity::class)->latest('id');
    }

    public function isOpen(): bool
    {
        return in_array($this->stage, self::OPEN, true);
    }

    public function scopeOpen($query)
    {
        return $query->whereIn('stage', self::OPEN);
    }

    public function scopeDue($query)
    {
        return $query->open()->whereNotNull('next_follow_up_at')->where('next_follow_up_at', '<=', now());
    }
}
