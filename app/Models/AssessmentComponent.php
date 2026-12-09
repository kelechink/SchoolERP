<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssessmentComponent extends Model
{
    use BelongsToSchool;

    protected $table = 'assessment_components';

    protected $fillable = ['section_id', 'name', 'max_score', 'is_exam', 'sort'];

    protected function casts(): array
    {
        return [
            'max_score' => 'integer',
            'is_exam' => 'boolean',
            'sort' => 'integer',
        ];
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }
}
