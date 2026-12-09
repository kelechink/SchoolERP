<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class FeeItem extends Model
{
    use BelongsToSchool, HasPublicUlid;

    public const CATEGORIES = ['tuition' => 'Tuition', 'development' => 'Development levy', 'books' => 'Books', 'uniform' => 'Uniform',
        'transport' => 'Transport', 'feeding' => 'Feeding', 'exam' => 'Exam fee', 'extracurricular' => 'Extracurricular', 'other' => 'Other'];

    protected $fillable = ['name', 'category', 'is_optional', 'priority', 'is_active'];

    protected function casts(): array
    {
        return ['is_optional' => 'boolean', 'is_active' => 'boolean'];
    }

    public function optionalStudents(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'optional_fee_student')->withTimestamps();
    }
}
