<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payslip extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $fillable = ['payroll_run_id', 'staff_id', 'basic_kobo', 'allowances', 'gross_kobo', 'deductions', 'deductions_kobo', 'net_kobo', 'days_late', 'days_absent', 'sent_at'];

    protected function casts(): array
    {
        return ['allowances' => 'array', 'deductions' => 'array', 'sent_at' => 'datetime'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class)->withTrashed();
    }
}
