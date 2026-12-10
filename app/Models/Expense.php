<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Expense extends Model
{
    use BelongsToSchool, HasPublicUlid, LogsActivity;

    public const METHODS = ['cash' => 'Cash', 'transfer' => 'Bank transfer', 'pos' => 'POS', 'cheque' => 'Cheque'];

    public const STATUSES = ['pending' => 'Waiting for approval', 'approved' => 'Approved', 'rejected' => 'Rejected'];

    protected $fillable = ['expense_category_id', 'term_id', 'spent_on', 'amount_kobo', 'payee', 'method', 'reference', 'description',
        'receipt_path', 'status', 'recorded_by', 'approved_by', 'approved_at', 'review_note'];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['spent_on' => 'date', 'amount_kobo' => 'integer', 'approved_at' => 'datetime'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['amount_kobo', 'payee', 'method', 'status', 'expense_category_id', 'spent_on', 'review_note'])->logOnlyDirty();
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
