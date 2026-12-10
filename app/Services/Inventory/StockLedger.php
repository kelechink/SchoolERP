<?php

namespace App\Services\Inventory;

use App\Models\ItemVariant;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The only way stock on hand changes. Each change locks the variant row,
 * refuses to go below zero, and writes a movement with the user who made
 * it. Reservations (stock held for orders) are tracked separately and
 * never exceed what is available when they are made.
 */
class StockLedger
{
    /**
     * Change on hand by $quantity (+ in, - out).
     *
     * @param  array<string, mixed>  $attributes  extra movement columns (reason, store_order_id, ...)
     */
    public function move(ItemVariant $variant, int $quantity, string $type, User $user, array $attributes = []): StockMovement
    {
        throw_unless(array_key_exists($type, StockMovement::TYPES), new \InvalidArgumentException("Unknown movement type {$type}."));
        throw_if($quantity === 0, new StockException('The quantity must not be zero.'));

        return DB::transaction(function () use ($variant, $quantity, $type, $user, $attributes) {
            $fresh = ItemVariant::whereKey($variant->id)->lockForUpdate()->firstOrFail();
            $after = $fresh->on_hand + $quantity;
            if ($after < 0) {
                throw new StockException("Only {$fresh->on_hand} of ".$fresh->load('item')->name().' in stock.');
            }

            $fresh->forceFill(['on_hand' => $after])->save();
            $variant->setRawAttributes($fresh->getAttributes(), true);

            return StockMovement::create($attributes + [
                'item_variant_id' => $fresh->id, 'type' => $type, 'quantity' => $quantity, 'on_hand_after' => $after,
                'unit_cost_kobo' => $attributes['unit_cost_kobo'] ?? $fresh->unit_cost_kobo, 'user_id' => $user->id,
            ]);
        });
    }

    /** Hold stock for an order. Fails if not enough is available. */
    public function reserve(ItemVariant $variant, int $quantity): void
    {
        DB::transaction(function () use ($variant, $quantity) {
            $fresh = ItemVariant::with('item')->whereKey($variant->id)->lockForUpdate()->firstOrFail();
            if ($fresh->available() < $quantity) {
                throw new StockException($fresh->available() === 0 ? $fresh->name().' is out of stock.' : 'Only '.$fresh->available().' of '.$fresh->name().' left.');
            }
            $fresh->forceFill(['reserved' => $fresh->reserved + $quantity])->save();
        });
    }

    public function release(ItemVariant $variant, int $quantity): void
    {
        DB::transaction(function () use ($variant, $quantity) {
            $fresh = ItemVariant::whereKey($variant->id)->lockForUpdate()->firstOrFail();
            $fresh->forceFill(['reserved' => max(0, $fresh->reserved - $quantity)])->save();
        });
    }

    /**
     * Hand reserved stock over (a sale collected): on hand and reserved both
     * fall. Fails if the store no longer holds it.
     */
    public function collect(ItemVariant $variant, int $quantity, User $user, array $attributes = []): StockMovement
    {
        return DB::transaction(function () use ($variant, $quantity, $user, $attributes) {
            $movement = $this->move($variant, -$quantity, 'sale', $user, $attributes);
            $this->release($variant, $quantity);

            return $movement;
        });
    }
}
