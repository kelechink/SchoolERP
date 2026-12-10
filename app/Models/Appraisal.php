<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Appraisal extends Model
{
    use BelongsToSchool, HasPublicUlid;

    /** Rated 1–5 by the appraiser. */
    public const CRITERIA = [
        'knowledge' => 'Subject knowledge',
        'planning' => 'Lesson planning and preparation',
        'delivery' => 'Teaching and class management',
        'assessment' => 'Marking and assessment',
        'punctuality' => 'Punctuality and attendance',
        'conduct' => 'Conduct and teamwork',
        'parents' => 'Relationship with parents',
    ];

    public const SCALE = [5 => 'Outstanding', 4 => 'Very good', 3 => 'Good', 2 => 'Needs improvement', 1 => 'Unsatisfactory'];

    protected $fillable = ['staff_id', 'term_id', 'appraiser_id', 'indicators', 'ratings', 'overall', 'strengths', 'improvements', 'status', 'staff_comment', 'shared_at', 'acknowledged_at'];

    protected function casts(): array
    {
        return ['indicators' => 'array', 'ratings' => 'array', 'shared_at' => 'datetime', 'acknowledged_at' => 'datetime'];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function appraiser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'appraiser_id');
    }
}
