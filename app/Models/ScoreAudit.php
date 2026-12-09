<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScoreAudit extends Model
{
    use BelongsToSchool;

    protected $fillable = ['score_id', 'old_value', 'new_value', 'reason', 'after_publication', 'client_id', 'user_id', 'ip_address'];

    protected function casts(): array
    {
        return [
            'old_value' => 'decimal:2',
            'new_value' => 'decimal:2',
            'after_publication' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public const UPDATED_AT = null;

    public function score(): BelongsTo
    {
        return $this->belongsTo(Score::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
