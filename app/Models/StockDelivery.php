<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockDelivery extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $fillable = ['supplier_id', 'invoice_no', 'invoice_path', 'received_on', 'total_cost_kobo', 'paid_kobo', 'notes', 'received_by'];

    protected function casts(): array
    {
        return ['received_on' => 'date', 'total_cost_kobo' => 'integer', 'paid_kobo' => 'integer'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function owedKobo(): int
    {
        return max(0, $this->total_cost_kobo - $this->paid_kobo);
    }
}
