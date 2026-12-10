<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreCashReconciliation extends Model
{
    use BelongsToSchool;

    protected $fillable = ['for_date', 'storekeeper_id', 'expected_kobo', 'counted_kobo', 'notes', 'reconciled_by'];

    protected function casts(): array
    {
        return ['for_date' => 'date', 'expected_kobo' => 'integer', 'counted_kobo' => 'integer'];
    }

    public function storekeeper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'storekeeper_id');
    }

    public function reconciler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reconciled_by');
    }
}
