<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassBookList extends Model
{
    use BelongsToSchool;

    protected $fillable = ['term_id', 'school_class_id', 'inventory_item_id', 'quantity', 'is_required'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'is_required' => 'boolean'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }
}
