<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use App\Models\Concerns\HasPublicUlid;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Discount extends Model
{
    use BelongsToSchool, HasPublicUlid;

    protected $fillable = ['name', 'type', 'value', 'fee_item_id', 'is_active'];

    protected function casts(): array
    {
        return ['value' => 'integer', 'is_active' => 'boolean'];
    }

    public function feeItem(): BelongsTo
    {
        return $this->belongsTo(FeeItem::class);
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class)->withTimestamps();
    }

    /** The discount on one line amount. */
    public function amountOn(int $amountKobo): int
    {
        return $this->type === 'percent'
            ? intdiv($amountKobo * min(100, $this->value), 100)
            : min($amountKobo, $this->value);
    }

    public function describe(): string
    {
        return $this->type === 'percent' ? $this->value.'%' : Money::format($this->value);
    }
}
