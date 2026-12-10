<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiMessage extends Model
{
    use BelongsToSchool;

    protected $fillable = ['ai_conversation_id', 'role', 'channel', 'body', 'status', 'message_id', 'user_id', 'meta'];

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'ai_conversation_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function outbound(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'message_id');
    }
}
