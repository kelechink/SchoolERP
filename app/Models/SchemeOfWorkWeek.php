<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchemeOfWorkWeek extends Model
{
    use BelongsToSchool;

    protected $fillable = ['scheme_of_work_id', 'week', 'topic', 'objectives', 'resources'];

    protected function casts(): array
    {
        return ['week' => 'integer'];
    }

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(SchemeOfWork::class, 'scheme_of_work_id');
    }
}
