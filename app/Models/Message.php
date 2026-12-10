<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $fillable = ['channel', 'sender', 'to', 'guardian_id', 'student_id', 'broadcast_id', 'kind', 'body', 'status', 'provider_id', 'error', 'send_after', 'sent_at'];

    protected function casts(): array
    {
        return ['send_after' => 'datetime', 'sent_at' => 'datetime'];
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
