<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class ExpenseCategory extends Model
{
    use BelongsToSchool;

    public const DEFAULTS = ['Diesel and power', 'Repairs and maintenance', 'Teaching materials', 'Exam and registration fees', 'Utilities and internet',
        'Cleaning and sanitation', 'Transport and fuel', 'Rent and levies', 'Staff welfare', 'Events', 'Bank charges', 'Other'];

    protected $fillable = ['name', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** Give a school the usual categories the first time it records an expense. */
    public static function ensureDefaults(): void
    {
        if (! self::query()->exists()) {
            foreach (self::DEFAULTS as $name) {
                self::create(['name' => $name]);
            }
        }
    }
}
