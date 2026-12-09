<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DedicatedAccount extends Model
{
    use BelongsToSchool;

    protected $fillable = ['student_id', 'customer_code', 'bank_name', 'account_number', 'account_name', 'status'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
