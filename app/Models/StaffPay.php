<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A staff member's salary structure and bank details. Bank details are encrypted at rest. */
class StaffPay extends Model
{
    use BelongsToSchool;

    protected $table = 'staff_pay';

    protected $fillable = ['staff_id', 'basic_kobo', 'allowances', 'pension', 'paye', 'bank_name', 'account_number', 'account_name'];

    protected $hidden = ['bank_name', 'account_number', 'account_name'];

    protected function casts(): array
    {
        return [
            'allowances' => 'array', 'pension' => 'boolean', 'paye' => 'boolean',
            'bank_name' => 'encrypted', 'account_number' => 'encrypted', 'account_name' => 'encrypted',
        ];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function allowancesKobo(): int
    {
        return (int) collect($this->allowances ?? [])->sum('kobo');
    }

    public function grossKobo(): int
    {
        return $this->basic_kobo + $this->allowancesKobo();
    }

    /** "0123456789" → "******6789". */
    public function maskedAccount(): ?string
    {
        return $this->account_number ? str_repeat('*', max(0, strlen($this->account_number) - 4)).substr($this->account_number, -4) : null;
    }
}
