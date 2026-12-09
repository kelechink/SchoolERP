<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportBatch extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $fillable = ['term_id', 'class_arm_id', 'requested_by', 'status', 'path', 'count', 'error'];

    protected function casts(): array
    {
        return [
            'count' => 'integer',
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
}
