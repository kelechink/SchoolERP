<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
        'logo_path', 'primary_colour', 'secondary_colour', 'setup_fee_status', 'is_founding', 'settings', 'account_manager_id', 'school_group_id', 'campus_name',
    ];

    protected function casts(): array
    {
        return [
            'is_founding' => 'boolean',
            'settings' => 'array',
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

    public function group(): BelongsTo
    {
        return $this->belongsTo(SchoolGroup::class, 'school_group_id');
    }

    /** The name to show in a campus switcher: the campus name, else the school name. */
    public function campusLabel(): string
    {
        return $this->campus_name ?: $this->name;
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(SchoolContract::class);
    }

    public function accountManager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'account_manager_id');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** A school setting, falling back to config('figureedu.school_settings'). */
    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings ?? [], $key, config('figureedu.school_settings.'.$key, $default));
    }

    public function putSettings(array $values): void
    {
        $this->settings = array_replace($this->settings ?? [], $values);
        $this->save();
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
