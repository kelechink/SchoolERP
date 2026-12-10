<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchoolClass extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $table = 'school_classes';

    protected $fillable = ['section_id', 'name', 'standard_key', 'national_code', 'level', 'is_final'];

    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'is_final' => 'boolean',
        ];
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function arms(): HasMany
    {
        return $this->hasMany(ClassArm::class)->orderBy('name');
    }

    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'class_subjects')
            ->withPivot(['is_optional', 'school_id'])
            ->withTimestamps()
            ->orderBy('subjects.name');
    }

    /** Attach subjects, stamping the pivot with the school id. */
    public function syncSubjects(array $subjectIds): void
    {
        $this->subjects()->sync(collect($subjectIds)->mapWithKeys(fn ($id) => [$id => ['school_id' => $this->school_id]])->all());
    }

    public function nextClass(): ?self
    {
        return static::where('level', '>', $this->level)->orderBy('level')->first();
    }
}
