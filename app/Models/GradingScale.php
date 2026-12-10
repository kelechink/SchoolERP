<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GradingScale extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $table = 'grading_scales';

    protected $fillable = ['name', 'type'];

    public function bands(): HasMany
    {
        return $this->hasMany(GradeBand::class)->orderByDesc('min_score');
    }

    /** @return array{grade: string, remark: ?string, point: ?float}|null */
    public function gradeFor(float $score): ?array
    {
        $bands = $this->relationLoaded('bands') ? $this->bands : $this->bands()->get();
        // Highest band whose floor the score reaches, so fractions between
        // bands (e.g. 49.995 between 49.99 and 50) fall into the lower one.
        $band = $bands->sortByDesc(fn (GradeBand $b) => (float) $b->min_score)
            ->first(fn (GradeBand $b) => $score >= (float) $b->min_score);

        if ($this->type === 'percentage') {
            // The total itself is the grade; bands only add the letter and remark.
            return ['grade' => rtrim(rtrim(number_format($score, 1), '0'), '.').'%', 'remark' => $band ? trim($band->grade.' · '.$band->remark, ' ·') : null, 'point' => $band?->point === null ? null : (float) $band->point];
        }

        return $band ? ['grade' => $band->grade, 'remark' => $band->remark, 'point' => $band->point === null ? null : (float) $band->point] : null;
    }
}
