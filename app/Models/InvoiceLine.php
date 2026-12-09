<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceLine extends Model
{
    use BelongsToSchool;

    protected $fillable = ['invoice_id', 'fee_item_id', 'description', 'amount_kobo', 'discount_kobo', 'paid_kobo', 'sort', 'is_carry_forward'];

    protected function casts(): array
    {
        return ['amount_kobo' => 'integer', 'discount_kobo' => 'integer', 'paid_kobo' => 'integer', 'is_carry_forward' => 'boolean'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function feeItem(): BelongsTo
    {
        return $this->belongsTo(FeeItem::class);
    }

    public function balanceKobo(): int
    {
        return max(0, $this->amount_kobo - $this->discount_kobo - $this->paid_kobo);
    }
}
