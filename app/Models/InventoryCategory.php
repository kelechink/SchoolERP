<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryCategory extends Model
{
    use BelongsToSchool;

    public const DEFAULTS = [
        ['Textbooks', false], ['Uniforms', false], ['Sportswear', false], ['Stationery', false],
        ['Utilities and consumables', true],
    ];

    protected $fillable = ['name', 'is_consumable', 'sort'];

    protected function casts(): array
    {
        return ['is_consumable' => 'boolean'];
    }

    /** The standard categories, created the first time a school opens inventory. */
    public static function ensureDefaults(): void
    {
        if (static::exists()) {
            return;
        }
        foreach (self::DEFAULTS as $i => [$name, $consumable]) {
            static::create(['name' => $name, 'is_consumable' => $consumable, 'sort' => $i + 1]);
        }
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventoryItem::class);
    }
}
