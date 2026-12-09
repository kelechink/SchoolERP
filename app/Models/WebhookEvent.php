<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Platform-level log of provider webhooks; not tenant-scoped (the school is found from the payload). */
class WebhookEvent extends Model
{
    protected $fillable = ['provider', 'event_key', 'event', 'school_id', 'outcome', 'payload'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
