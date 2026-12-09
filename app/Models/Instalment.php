<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Instalment extends Model
{
    use BelongsToSchool;

    protected $fillable = ['invoice_id', 'due_on', 'amount_kobo'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'amount_kobo' => 'integer'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
