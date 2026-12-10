<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something the bursar must approve: a price change, a refund, a staff issue or adding an order to the fees invoice. */
class InventoryRequest extends Model
{
    use BelongsToSchool, HasPublicUlid;

    public const KINDS = ['price' => 'Price change', 'refund' => 'Refund', 'issue' => 'Issue to staff', 'invoice' => 'Add to fees invoice'];

    protected $fillable = ['kind', 'status', 'item_variant_id', 'store_order_id', 'department_id', 'staff_id', 'payload', 'reason',
        'requested_by', 'decided_by', 'decided_at', 'decision_note'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'decided_at' => 'datetime'];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ItemVariant::class, 'item_variant_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(StoreOrder::class, 'store_order_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
