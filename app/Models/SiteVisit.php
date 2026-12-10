<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SiteVisit extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $fillable = ['visited_on', 'visitor', 'work_done', 'follow_ups', 'signed_off_by', 'signed_off_at'];

    protected function casts(): array
    {
        return ['visited_on' => 'date', 'signed_off_at' => 'datetime'];
    }

    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_off_by');
    }
}
