<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A staff loan or salary advance, recovered from salary each month. */
class StaffLoan extends Model
{
    use BelongsToSchool, HasPublicUlid;

    public const KINDS = ['loan' => 'Loan', 'advance' => 'Salary advance'];

    protected $fillable = ['staff_id', 'kind', 'amount_kobo', 'monthly_kobo', 'balance_kobo', 'note', 'status', 'created_by'];

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    /** What to recover this month. */
    public function dueKobo(): int
    {
        return $this->status === 'active' ? min($this->monthly_kobo, $this->balance_kobo) : 0;
    }
}
