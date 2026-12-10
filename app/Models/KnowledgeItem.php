<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KnowledgeItem extends Model
{
    use BelongsToSchool, HasPublicUlid;

    public const CATEGORIES = [
        'calendar' => 'Term dates and calendar', 'fees' => 'Fees and payment options', 'bank' => 'Bank details',
        'uniform' => 'Uniform', 'books' => 'Book lists', 'hours' => 'School hours', 'transport' => 'Transport',
        'contacts' => 'Contacts', 'policy' => 'Policies', 'faq' => 'Frequently asked', 'other' => 'Other',
    ];

    protected $fillable = ['category', 'title', 'body', 'status', 'source', 'system_key', 'owner_id', 'reviewed_on', 'expires_on'];

    protected function casts(): array
    {
        return ['reviewed_on' => 'date', 'expires_on' => 'date'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function chunks(): HasMany
    {
        return $this->hasMany(KnowledgeChunk::class);
    }

    /** Published and not expired: the only items parents' answers may use. */
    public function scopeUsable(Builder $query): Builder
    {
        return $query->where('status', 'published')
            ->where(fn ($q) => $q->whereNull('expires_on')->orWhereDate('expires_on', '>=', today()));
    }

    public function isUsable(): bool
    {
        return $this->status === 'published' && (! $this->expires_on || ! $this->expires_on->isPast() || $this->expires_on->isToday());
    }
}
