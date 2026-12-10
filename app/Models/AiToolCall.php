<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class AiToolCall extends Model
{
    use BelongsToSchool;

    protected $fillable = ['ai_conversation_id', 'ai_message_id', 'tool', 'input', 'output', 'is_error'];

    protected function casts(): array
    {
        return ['input' => 'array', 'output' => 'array', 'is_error' => 'boolean'];
    }
}
