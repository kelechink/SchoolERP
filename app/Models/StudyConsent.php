<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One parent's decision to turn the study helper on or off for a child. Never edited. */
class StudyConsent extends Model
{
    use BelongsToSchool;

    public const UPDATED_AT = null;

    protected $fillable = ['student_id', 'guardian_id', 'user_id', 'action', 'form_version', 'ip', 'user_agent'];

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }
}
