<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class School extends Model
{
    use HasFactory, HasPublicUlid, LogsActivity, SoftDeletes;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_READ_ONLY = 'read_only';

    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = [
        'name', 'slug', 'plan', 'status', 'email', 'phone', 'address',
        'logo_path', 'primary_colour', 'secondary_colour', 'setup_fee_status', 'is_founding',
    ];

    protected function casts(): array
    {
        return [
            'is_founding' => 'boolean',
        ];
    }

    public function domains(): HasMany
    {
        return $this->hasMany(SchoolDomain::class);
    }

    public function modules(): HasMany
    {
        return $this->hasMany(SchoolModule::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function hasModule(string $module): bool
    {
        $modules = $this->relationLoaded('modules') ? $this->modules : $this->modules()->get();

        return $modules->contains(fn (SchoolModule $m) => $m->module === $module && $m->enabled);
    }

    /** The school's default address on the platform domain. */
    public function platformHost(): string
    {
        return $this->slug.'.'.config('figureedu.domain');
    }

    public function isReadOnly(): bool
    {
        return $this->status === self::STATUS_READ_ONLY;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'slug', 'plan', 'status', 'setup_fee_status', 'is_founding'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
