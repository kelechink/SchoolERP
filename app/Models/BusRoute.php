<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BusRoute extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $fillable = ['name', 'notes', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function stops(): HasMany
    {
        return $this->hasMany(BusStop::class)->orderBy('sort')->orderBy('id');
    }

    public function buses(): HasMany
    {
        return $this->hasMany(Bus::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(BusAssignment::class);
    }
}
