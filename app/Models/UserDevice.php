<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A browser a person has signed in from. Looked up by user, so not school-scoped. */
class UserDevice extends Model
{
    public $timestamps = false;

    protected $fillable = ['school_id', 'fingerprint', 'label', 'ip_address', 'trust_token_hash', 'trusted_until', 'first_seen_at', 'last_seen_at'];

    protected $hidden = ['trust_token_hash'];

    protected function casts(): array
    {
        return ['trusted_until' => 'datetime', 'first_seen_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
