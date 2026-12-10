<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A time-limited, read-only support visit to a school, with the reason recorded. */
class SupportSession extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $fillable = ['school_id', 'admin_id', 'as_user_id', 'reason', 'ticket_ref', 'expires_at', 'ended_at'];

    protected $attributes = ['ticket_ref' => null, 'ended_at' => null];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id')->withoutGlobalScopes();
    }

    public function asUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'as_user_id')->withoutGlobalScopes();
    }

    public function isLive(): bool
    {
        return $this->ended_at === null && $this->expires_at->isFuture();
    }
}
