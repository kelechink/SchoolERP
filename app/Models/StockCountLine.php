<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockCountLine extends Model
{
    use BelongsToSchool;

    protected $fillable = ['stock_count_id', 'item_variant_id', 'expected', 'counted'];

    protected function casts(): array
    {
        return ['expected' => 'integer', 'counted' => 'integer'];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ItemVariant::class, 'item_variant_id');
    }

    public function variance(): ?int
    {
        return $this->counted === null ? null : $this->counted - $this->expected;
    }
}
