<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreOrderItem extends Model
{
    use BelongsToSchool;

    protected $fillable = ['store_order_id', 'item_variant_id', 'description', 'quantity', 'collected_quantity', 'unit_price_kobo', 'unit_cost_kobo'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'collected_quantity' => 'integer', 'unit_price_kobo' => 'integer', 'unit_cost_kobo' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(StoreOrder::class, 'store_order_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ItemVariant::class, 'item_variant_id');
    }

    public function remaining(): int
    {
        return max(0, $this->quantity - $this->collected_quantity);
    }
}
