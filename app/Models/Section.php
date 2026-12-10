<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Section extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $table = 'sections';

    protected $fillable = ['name', 'code', 'curriculum', 'grading_scale_id', 'report_template', 'report_design', 'sort'];

    protected function casts(): array
    {
        return [
            'sort' => 'integer',
            'report_design' => 'array',
        ];
    }

    public function classes(): HasMany
    {
        return $this->hasMany(SchoolClass::class)->orderBy('level');
    }

    public function components(): HasMany
    {
        return $this->hasMany(AssessmentComponent::class)->orderBy('sort');
    }

    public function gradingScale(): BelongsTo
    {
        return $this->belongsTo(GradingScale::class);
    }
}
