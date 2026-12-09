<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Guardian extends Model
{
    use BelongsToSchool, HasFactory, HasPublicUlid, LogsActivity, SoftDeletes;

    protected $fillable = ['title', 'name', 'phone', 'alt_phone', 'email', 'occupation', 'address'];

    protected function phone(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => Phone::normalize($value) ?? $value);
    }

    protected function altPhone(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => $value ? (Phone::normalize($value) ?? $value) : null);
    }

    protected function email(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => $value ? strtolower(trim($value)) : null);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class)
            ->withPivot(['relationship', 'is_primary', 'school_id'])
            ->withTimestamps();
    }

    /** Find by phone (any format) or create: this is how siblings share one parent. */
    public static function findOrCreateByPhone(string $phone, array $attributes = []): self
    {
        $normalized = Phone::normalize($phone) ?? $phone;

        return static::firstOrCreate(['phone' => $normalized], $attributes + ['phone' => $normalized]);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['name', 'phone', 'email'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
