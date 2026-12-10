<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Promotion extends Model
{
    use BelongsToSchool;

    public const DECISIONS = ['promote' => 'Promote', 'repeat' => 'Repeat the class', 'graduate' => 'Graduate', 'leave' => 'Leaving'];

    protected $fillable = ['from_session_id', 'to_session_id', 'student_id', 'from_arm_id', 'to_arm_id', 'decision', 'average', 'overridden', 'decided_by'];

    protected function casts(): array
    {
        return ['average' => 'decimal:2', 'overridden' => 'boolean'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function fromArm(): BelongsTo
    {
        return $this->belongsTo(ClassArm::class, 'from_arm_id');
    }

    public function toArm(): BelongsTo
    {
        return $this->belongsTo(ClassArm::class, 'to_arm_id');
    }
}
