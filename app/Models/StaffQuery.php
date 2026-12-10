<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A query (formal warning asking for an explanation) or a commendation. */
class StaffQuery extends Model
{
    use BelongsToSchool, HasPublicUlid;

    public const KINDS = ['query' => 'Query', 'commendation' => 'Commendation'];

    protected $fillable = ['staff_id', 'kind', 'subject', 'details', 'issued_by', 'response', 'responded_at'];

    protected function casts(): array
    {
        return ['responded_at' => 'datetime'];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
