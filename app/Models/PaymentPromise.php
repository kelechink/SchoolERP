<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentPromise extends Model
{
    use BelongsToSchool;

    protected $fillable = ['guardian_id', 'student_id', 'ai_conversation_id', 'promised_on', 'amount_kobo', 'balance_kobo', 'status', 'reminded_at'];

    protected function casts(): array
    {
        return ['promised_on' => 'date', 'reminded_at' => 'datetime', 'amount_kobo' => 'integer', 'balance_kobo' => 'integer'];
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
