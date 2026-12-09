<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Payment extends Model
{
    use BelongsToSchool, HasPublicUlid, LogsActivity;

    public const METHODS = ['cash' => 'Cash', 'transfer' => 'Bank transfer', 'pos' => 'POS', 'bank_deposit' => 'Bank deposit',
        'paystack' => 'Paystack (online)', 'dedicated_account' => 'Dedicated account transfer'];

    public const MANUAL_METHODS = ['cash', 'transfer', 'pos', 'bank_deposit'];

    protected $fillable = [
        'student_id', 'invoice_id', 'amount_kobo', 'unallocated_kobo', 'method', 'status', 'reference', 'receipt_no',
        'payer_name', 'payer_email', 'note', 'evidence_path', 'paid_at', 'recorded_by', 'approved_by', 'approved_at',
        'rejection_reason', 'gateway_data',
    ];

    protected $hidden = ['gateway_data'];

    protected function casts(): array
    {
        return [
            'amount_kobo' => 'integer', 'unallocated_kobo' => 'integer', 'paid_at' => 'datetime',
            'approved_at' => 'datetime', 'gateway_data' => 'array',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['amount_kobo', 'method', 'status', 'reference', 'receipt_no', 'approved_by', 'rejection_reason'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isSuccessful(): bool
    {
        return $this->status === 'successful';
    }
}
