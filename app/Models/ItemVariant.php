<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One stockable thing (an item in a size, class or colour). on_hand and
 * reserved are not fillable: they change only through StockLedger, which
 * writes a movement for every change.
 */
class ItemVariant extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $fillable = ['inventory_item_id', 'label', 'school_class_id', 'sku', 'unit_cost_kobo', 'price_kobo', 'reorder_level', 'location', 'is_active'];

    protected function casts(): array
    {
        return ['unit_cost_kobo' => 'integer', 'price_kobo' => 'integer', 'on_hand' => 'integer', 'reserved' => 'integer',
            'reorder_level' => 'integer', 'is_active' => 'boolean'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /** What can still be sold: on hand less what is held for orders. */
    public function available(): int
    {
        return max(0, $this->on_hand - $this->reserved);
    }

    public function name(): string
    {
        $item = $this->item;

        return $item->name.($this->label && $this->label !== 'Standard' ? ' ('.$this->label.')' : '');
    }

    /** in stock, low or out. */
    public function stockStatus(): string
    {
        return match (true) {
            $this->on_hand === 0 => 'out',
            $this->on_hand <= $this->reorder_level => 'low',
            default => 'in',
        };
    }
}
