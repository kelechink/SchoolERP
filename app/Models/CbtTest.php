<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CbtTest extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $fillable = ['term_id', 'subject_id', 'school_class_id', 'arm_ids', 'title', 'instructions', 'duration_minutes', 'opens_at', 'closes_at',
        'question_ids', 'question_count', 'shuffle', 'show_score', 'assessment_component_id', 'status', 'scores_sent_at', 'created_by'];

    protected function casts(): array
    {
        return ['arm_ids' => 'array', 'question_ids' => 'array', 'opens_at' => 'datetime', 'closes_at' => 'datetime',
            'shuffle' => 'boolean', 'show_score' => 'boolean', 'scores_sent_at' => 'datetime'];
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(AssessmentComponent::class, 'assessment_component_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(CbtAttempt::class);
    }

    public function isOpen(): bool
    {
        return $this->status === 'published' && now()->between($this->opens_at, $this->closes_at);
    }

    public function arms()
    {
        return ClassArm::whereIn('id', $this->arm_ids ?? [])->get();
    }
}
