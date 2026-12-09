<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResultPublication extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $fillable = ['term_id', 'class_arm_id', 'status', 'approved_by', 'approved_at', 'published_by', 'published_at', 'computed_at'];

    protected function casts(): array
    {
        return [
            'approved_at' => 'datetime',
            'published_at' => 'datetime',
            'computed_at' => 'datetime',
        ];
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function classArm(): BelongsTo
    {
        return $this->belongsTo(ClassArm::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    public static function for(Term $term, ClassArm $arm): self
    {
        return static::firstOrCreate(['term_id' => $term->id, 'class_arm_id' => $arm->id], ['status' => 'draft']);
    }

    public static function isLocked(int $termId, int $armId): bool
    {
        return static::where(['term_id' => $termId, 'class_arm_id' => $armId, 'status' => 'published'])->exists();
    }
}
