<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A school's own WhatsApp Business number on the Meta Cloud API. Messages go
 * out from it, with the school's name on the chat, once it is connected.
 * Credentials are encrypted at rest and never shown back in full.
 */
class WhatsAppAccount extends Model
{
    use BelongsToSchool;

    protected $table = 'whatsapp_accounts';

    public const STATUSES = ['draft' => 'Not checked yet', 'connected' => 'Connected', 'failed' => 'Needs attention', 'paused' => 'Paused'];

    protected $fillable = ['status', 'phone_number_id', 'business_account_id', 'access_token', 'app_secret', 'template', 'template_language',
        'webhook_key', 'verify_token', 'display_phone', 'verified_name', 'quality_rating', 'last_error', 'connected_at', 'checked_at', 'webhook_seen_at'];

    protected $hidden = ['access_token', 'app_secret', 'verify_token'];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'app_secret' => 'encrypted',
            'connected_at' => 'datetime',
            'checked_at' => 'datetime',
            'webhook_seen_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $a) {
            $a->webhook_key ??= Str::lower(Str::random(32));
            $a->verify_token ??= Str::random(24);
            $a->status ??= 'draft';
            $a->template_language ??= 'en';
        });
    }

    public function isLive(): bool
    {
        return $this->status === 'connected';
    }

    /** The connected account of the current school, if any. */
    public static function live(): ?self
    {
        return static::where('status', 'connected')->first();
    }

    public function maskedToken(): string
    {
        $t = (string) $this->access_token;

        return strlen($t) > 8 ? substr($t, 0, 4).str_repeat('•', 8).substr($t, -4) : '••••';
    }
}
