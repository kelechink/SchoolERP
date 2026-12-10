<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KnowledgeDocument extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $fillable = ['title', 'path', 'original_name', 'status', 'owner_id', 'reviewed_on', 'expires_on', 'chunk_count'];

    protected function casts(): array
    {
        return ['reviewed_on' => 'date', 'expires_on' => 'date', 'chunk_count' => 'integer'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function chunks(): HasMany
    {
        return $this->hasMany(KnowledgeChunk::class);
    }
}
