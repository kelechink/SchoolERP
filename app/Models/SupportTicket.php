<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupportTicket extends Model
{
    use BelongsToSchool, HasPublicUlid;

    public const CATEGORIES = ['login' => 'Cannot log in', 'payments' => 'Payments not posting', 'results' => 'Results', 'fees' => 'Fees setup',
        'messages' => 'Messages and WhatsApp', 'training' => 'Training or how-to', 'data' => 'Data import or correction', 'other' => 'Something else'];

    public const PRIORITIES = ['urgent' => 'Urgent', 'normal' => 'Normal', 'low' => 'Low'];

    /** Categories that are urgent by the service commitments. */
    public const URGENT_CATEGORIES = ['login', 'payments'];

    protected $fillable = ['raised_by', 'subject', 'category', 'priority', 'status', 'first_response_at', 'resolved_at'];

    protected function casts(): array
    {
        return ['first_response_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function raiser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'raised_by');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class)->orderBy('id');
    }

    /** Minutes to the first Figuraid reply, or so far if none yet. */
    public function responseMinutes(): int
    {
        return (int) $this->created_at->diffInMinutes($this->first_response_at ?? now());
    }

    /** Target: urgent within 30 minutes, others within 4 hours (working hours not modelled). */
    public function responseTargetMinutes(): int
    {
        return $this->priority === 'urgent' ? 30 : 240;
    }

    public function isOverdue(): bool
    {
        return $this->first_response_at === null && $this->status !== 'resolved' && $this->responseMinutes() > $this->responseTargetMinutes();
    }
}
