<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One conversation per parent across WhatsApp and the portal chat. */
class AiConversation extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $fillable = ['guardian_id', 'phone', 'channel', 'status', 'last_message_at', 'staff_read_at'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime', 'staff_read_at' => 'datetime'];
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class)->orderBy('id');
    }

    public function toolCalls(): HasMany
    {
        return $this->hasMany(AiToolCall::class)->orderBy('id');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(HandoverTicket::class);
    }

    public static function forGuardian(Guardian $guardian, string $channel): self
    {
        $conversation = static::firstOrCreate(['guardian_id' => $guardian->id], ['phone' => $guardian->phone, 'channel' => $channel]);
        $conversation->channel !== $channel && $conversation->update(['channel' => $channel]);

        return $conversation;
    }

    public static function forPhone(string $phone, string $channel): self
    {
        $guardian = Guardian::where('phone', $phone)->first();

        return $guardian ? static::forGuardian($guardian, $channel)
            : static::firstOrCreate(['phone' => $phone, 'guardian_id' => null], ['channel' => $channel]);
    }

    public function displayName(): string
    {
        return $this->guardian?->name ?? ($this->phone ?: 'Unknown parent');
    }

    public function isUnread(): bool
    {
        return $this->last_message_at && (! $this->staff_read_at || $this->staff_read_at->lt($this->last_message_at));
    }
}
