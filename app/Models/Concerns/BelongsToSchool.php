<?php

namespace App\Models\Concerns;

use App\Models\School;
use App\Support\Tenancy\CurrentSchool;
use App\Support\Tenancy\SchoolScope;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Every tenant-owned model uses this trait. While a school is current, all
 * queries are filtered to it and new records are stamped with its id.
 */
trait BelongsToSchool
{
    public static function bootBelongsToSchool(): void
    {
        static::addGlobalScope(new SchoolScope);

        static::creating(function ($model) {
            $schoolId = app(CurrentSchool::class)->id();

            if ($schoolId === null) {
                return;
            }

            if ($model->school_id === null) {
                $model->school_id = $schoolId;
            } elseif ((int) $model->school_id !== $schoolId) {
                throw new \LogicException('Cannot create a record for another school.');
            }
        });

        static::updating(function ($model) {
            $schoolId = app(CurrentSchool::class)->id();

            if ($model->isDirty('school_id') && $model->getOriginal('school_id') !== null) {
                throw new \LogicException('A record cannot be moved to another school.');
            }

            if ($schoolId !== null && (int) $model->school_id !== $schoolId) {
                throw new \LogicException('Cannot change a record of another school.');
            }
        });
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function initializeBelongsToSchool(): void
    {
        $this->mergeGuarded(['school_id']);
    }
}
