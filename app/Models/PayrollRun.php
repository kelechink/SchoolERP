<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollRun extends Model
{
    use BelongsToSchool, HasPublicUlid;

    public const STATUSES = ['draft' => 'Draft: being prepared', 'approved' => 'Approved: ready to pay', 'paid' => 'Paid'];

    protected $fillable = ['month', 'status', 'gross_kobo', 'deductions_kobo', 'net_kobo', 'prepared_by', 'approved_by', 'approved_at', 'paid_by', 'paid_at'];

    protected function casts(): array
    {
        return ['month' => 'date', 'approved_at' => 'datetime', 'paid_at' => 'datetime'];
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function label(): string
    {
        return $this->month->format('F Y');
    }
}
