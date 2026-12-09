<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TraitRating extends Model
{
    use BelongsToSchool;

    protected $fillable = ['term_id', 'student_id', 'domain', 'trait', 'rating'];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
