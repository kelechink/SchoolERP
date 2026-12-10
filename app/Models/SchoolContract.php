<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A signed agreement with a school (service agreement, data processing
 * agreement), kept by Figuraid. Back office only, so not tenant-scoped.
 */
class SchoolContract extends Model
{
    use HasPublicUlid;

    public const KINDS = ['service_agreement' => 'Service agreement', 'dpa' => 'Data processing agreement', 'other' => 'Other'];

    protected $fillable = ['school_id', 'kind', 'title', 'signed_on', 'renews_on', 'path', 'original_name', 'notes', 'uploaded_by'];

    protected function casts(): array
    {
        return ['signed_on' => 'date', 'renews_on' => 'date'];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** expired, due (within 60 days), ok or none */
    public function renewalState(): string
    {
        if (! $this->renews_on) {
            return 'none';
        }

        return $this->renews_on->isPast() ? 'expired' : ($this->renews_on->lte(today()->addDays(60)) ? 'due' : 'ok');
    }
}
