<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StoreOrder extends Model
{
    use BelongsToSchool, HasPublicUlid;

    public const STATUSES = [
        'pending' => 'Waiting for online payment', 'reserved' => 'Reserved, not paid', 'paid' => 'Paid, ready to collect',
        'partly_collected' => 'Partly collected', 'collected' => 'Collected', 'cancelled' => 'Cancelled', 'refunded' => 'Refunded',
    ];

    public const METHODS = ['paystack' => 'Card or transfer (online)', 'cash' => 'Cash at the store', 'pos' => 'POS at the store',
        'transfer' => 'Bank transfer at the store', 'invoice' => 'Added to the school fees invoice'];

    /** Orders still holding stock. */
    public const HOLDING = ['pending', 'reserved', 'paid', 'partly_collected'];

    protected $fillable = ['number', 'guardian_id', 'student_id', 'term_id', 'placed_by', 'channel', 'status', 'payment_method', 'total_kobo',
        'reference', 'pickup_code', 'reserved_until', 'paid_at', 'payment_recorded_by', 'invoice_line_id', 'gateway_data', 'collected_at', 'cancelled_reason'];

    protected function casts(): array
    {
        return ['total_kobo' => 'integer', 'reserved_until' => 'datetime', 'paid_at' => 'datetime', 'collected_at' => 'datetime', 'gateway_data' => 'array'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(StoreOrderItem::class);
    }

    public function pickups(): HasMany
    {
        return $this->hasMany(Pickup::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payment_recorded_by');
    }

    public function scopeUncollected(Builder $q): Builder
    {
        return $q->whereIn('status', ['paid', 'partly_collected']);
    }

    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }

    public function canCollect(): bool
    {
        return in_array($this->status, ['paid', 'partly_collected'], true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
