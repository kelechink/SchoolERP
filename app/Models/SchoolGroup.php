<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A multi-campus school: several campuses (each a school) under one owner. */
class SchoolGroup extends Model
{
    use HasPublicUlid;

    protected $fillable = ['name'];

    public function campuses(): HasMany
    {
        return $this->hasMany(School::class)->orderBy('id');
    }
}
