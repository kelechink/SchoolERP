<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One change to stock on hand. Written only by StockLedger; never edited. */
class StockMovement extends Model
{
    use BelongsToSchool;

    public const TYPES = ['opening' => 'Opening stock', 'delivery' => 'Delivery', 'sale' => 'Sale', 'issue' => 'Issued to staff',
        'damage' => 'Damaged', 'write_off' => 'Written off', 'count' => 'Stocktake adjustment', 'return' => 'Returned'];

    public const LOSSES = ['damage', 'write_off', 'count'];

    protected $fillable = ['item_variant_id', 'type', 'quantity', 'on_hand_after', 'unit_cost_kobo', 'unit_price_kobo', 'stock_delivery_id',
        'store_order_id', 'stock_count_id', 'inventory_request_id', 'department_id', 'staff_id', 'reason', 'user_id'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'on_hand_after' => 'integer', 'unit_cost_kobo' => 'integer', 'unit_price_kobo' => 'integer'];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ItemVariant::class, 'item_variant_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(StoreOrder::class, 'store_order_id');
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(StockDelivery::class, 'stock_delivery_id');
    }
}
