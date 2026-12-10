<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Figuraid's invoice to a school for a term. Platform data, not tenant data. */
class PlatformInvoice extends Model
{
    use HasPublicUlid;

    protected $fillable = ['school_id', 'number', 'period', 'student_count', 'group_student_count', 'price_per_student_kobo', 'discount_kobo', 'addons_kobo', 'addons', 'amount_kobo', 'due_on', 'status', 'paid_at', 'payment_reference', 'reminded_at'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'paid_at' => 'datetime', 'reminded_at' => 'datetime', 'addons' => 'array', 'addons_kobo' => 'integer'];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function daysOverdue(): int
    {
        return $this->status === 'unpaid' && $this->due_on->isPast() ? (int) $this->due_on->diffInDays(today()) : 0;
    }
}
