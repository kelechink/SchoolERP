<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class SchoolScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(CurrentSchool::class);

        if ($context->check()) {
            $builder->where($model->qualifyColumn('school_id'), $context->id());

            return;
        }

        // Outside the platform back office and console, no school means no
        // rows: a tenant query must never leak across schools by accident.
        if (! $context->isPlatform() && ! app()->runningInConsole()) {
            $builder->whereRaw('1 = 0');
        }
    }
}
