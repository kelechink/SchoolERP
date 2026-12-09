<?php

namespace App\Models;

use App\Support\Tenancy\CurrentSchool;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Activitylog\Models\Activity as BaseActivity;

/**
 * Audit trail entry: who changed what, when, from where, in which school.
 * Append-only: entries are never updated or deleted by the application.
 */
class Activity extends BaseActivity
{
    protected static function booted(): void
    {
        static::creating(function (Activity $activity) {
            if ($activity->school_id === null) {
                $activity->school_id = app(CurrentSchool::class)->id()
                    ?? ($activity->subject_type === (new School)->getMorphClass() ? $activity->subject_id : null)
                    ?? $activity->subject?->school_id;
            }

            if (app()->bound('request') && ! app()->runningInConsole()) {
                $activity->ip_address = request()->ip();
                $activity->user_agent = substr((string) request()->userAgent(), 0, 255);
            }
        });

        static::updating(fn () => throw new \LogicException('Audit log entries cannot be changed.'));
        static::deleting(fn () => throw new \LogicException('Audit log entries cannot be deleted.'));
    }

    public function scopeForSchool(Builder $query, School|int $school): Builder
    {
        return $query->where('school_id', $school instanceof School ? $school->id : $school);
    }
}
