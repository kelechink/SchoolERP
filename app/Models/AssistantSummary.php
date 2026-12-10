<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class AssistantSummary extends Model
{
    use BelongsToSchool;

    protected $fillable = ['for_date', 'body', 'stats'];

    protected function casts(): array
    {
        return ['for_date' => 'date', 'stats' => 'array'];
    }
}
