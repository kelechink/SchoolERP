<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A conversation passed to a person: complaints, disputes, anything the assistant is unsure of. */
class HandoverTicket extends Model
{
    use BelongsToSchool, HasPublicUlid;

    public const CATEGORIES = ['complaint' => 'Complaint', 'fees' => 'Fees', 'academic' => 'Academic', 'other' => 'Other'];

    /** Which staff inbox each category lands in. */
    public const ROUTES = ['complaint' => 'principal', 'fees' => 'bursar', 'academic' => 'principal', 'other' => 'admin_officer'];

    protected $fillable = ['ai_conversation_id', 'guardian_id', 'category', 'reason', 'summary', 'assigned_role', 'status', 'resolved_by', 'resolved_at'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'ai_conversation_id');
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
