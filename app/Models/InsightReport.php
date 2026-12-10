<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One week's AI insights for a school: at-risk students, weak subjects, a written summary. */
class InsightReport extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $fillable = ['term_id', 'week_starting', 'data', 'summary', 'written_by'];

    protected function casts(): array
    {
        return ['week_starting' => 'date', 'data' => 'array'];
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }
}
