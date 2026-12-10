<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudyMessage extends Model
{
    use BelongsToSchool;

    public const UPDATED_AT = null;

    protected $fillable = ['study_chat_id', 'role', 'body', 'screen', 'model', 'input_tokens', 'output_tokens', 'cost_kobo'];

    public function chat(): BelongsTo
    {
        return $this->belongsTo(StudyChat::class, 'study_chat_id');
    }
}
