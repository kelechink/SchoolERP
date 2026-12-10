<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CbtAttempt extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $fillable = ['cbt_test_id', 'student_id', 'pin', 'question_order', 'option_orders', 'answers', 'started_at', 'ends_at', 'submitted_at',
        'correct', 'total', 'percent', 'ip', 'extra_minutes'];

    protected $hidden = ['pin'];

    protected function casts(): array
    {
        return ['question_order' => 'array', 'option_orders' => 'array', 'answers' => 'array',
            'started_at' => 'datetime', 'ends_at' => 'datetime', 'submitted_at' => 'datetime'];
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(CbtTest::class, 'cbt_test_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function state(): string
    {
        return match (true) {
            $this->submitted_at !== null => 'submitted',
            $this->started_at !== null => 'in_progress',
            default => 'not_started',
        };
    }

    /** Time is up (the deadline has passed) but it was never submitted. */
    public function isOverdue(): bool
    {
        return $this->submitted_at === null && $this->ends_at !== null && $this->ends_at->isPast();
    }
}
