<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A student's move between campuses of one group; both records stay, linked here. */
class CampusTransfer extends Model
{
    use HasPublicUlid;

    protected $fillable = ['school_group_id', 'from_school_id', 'from_student_id', 'to_school_id', 'to_student_id', 'balance_kobo', 'reason', 'transferred_by'];

    public function fromSchool(): BelongsTo
    {
        return $this->belongsTo(School::class, 'from_school_id');
    }

    public function toSchool(): BelongsTo
    {
        return $this->belongsTo(School::class, 'to_school_id');
    }
}
