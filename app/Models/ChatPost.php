<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatPost extends Model
{
    use BelongsToSchool;

    protected $fillable = ['chat_thread_id', 'user_id', 'author', 'body', 'hidden_at', 'hidden_by', 'nudged_at'];

    protected function casts(): array
    {
        return ['hidden_at' => 'datetime', 'nudged_at' => 'datetime'];
    }

    public function thread(): BelongsTo
    {
        return $this->belongsTo(ChatThread::class, 'chat_thread_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
