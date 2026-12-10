<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChatThread extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $fillable = ['kind', 'class_arm_id', 'guardian_id', 'parents_can_post', 'last_post_at'];

    protected function casts(): array
    {
        return ['parents_can_post' => 'boolean', 'last_post_at' => 'datetime'];
    }

    public function classArm(): BelongsTo
    {
        return $this->belongsTo(ClassArm::class);
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(ChatPost::class);
    }

    public function isDirect(): bool
    {
        return $this->kind === 'direct';
    }

    /** What parents and staff see as the thread's name. */
    public function title(bool $forParent = false): string
    {
        return match ($this->kind) {
            'general' => 'Everyone at '.(app(CurrentSchool::class)->get()?->name ?? 'the school'),
            'class' => $this->classArm?->label().' parents',
            default => $forParent ? 'Message the school' : ($this->guardian?->name ?? 'Parent'),
        };
    }
}
