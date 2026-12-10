<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SafeguardingFlag extends Model
{
    use BelongsToSchool, HasPublicUlid;

    public const CATEGORIES = [
        'self_harm' => 'Self-harm or suicide',
        'ai_noticed' => 'Possible risk noticed by the AI',
        'abuse' => 'Abuse or being hurt',
        'bullying' => 'Bullying',
        'sexual' => 'Sexual content',
        'violence' => 'Weapons or violence',
        'drugs' => 'Drugs or alcohol',
        'grooming' => 'Contact from a stranger',
        'unsafe_reply' => 'AI reply held back',
        'reported_answer' => 'Answer reported by the pupil',
    ];

    protected $fillable = ['student_id', 'study_message_id', 'severity', 'category', 'detail', 'status', 'review_note', 'reviewed_by', 'reviewed_at'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(StudyMessage::class, 'study_message_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
