<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupportMessage extends Model
{
    use BelongsToSchool;

    protected $fillable = ['support_ticket_id', 'user_id', 'from_figuraid', 'body', 'attachment_path', 'attachment_name', 'is_ai'];

    protected function casts(): array
    {
        return ['from_figuraid' => 'boolean', 'is_ai' => 'boolean'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'support_ticket_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withoutGlobalScopes();
    }
}
