<?php

namespace App\Services\Inventory;

use App\Models\ItemVariant;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\StockDelivery;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Deliveries in, damages and write-offs out, and stocktakes. */
class StockOperations
{
    public function __construct(private StockLedger $ledger) {}

    /**
     * @param  list<array{variant: int, quantity: int, unit_cost_kobo: int}>  $lines
     */
    public function receive(?Supplier $supplier, array $lines, User $user, array $details = [], ?UploadedFile $invoice = null): StockDelivery
    {
        $lines = array_values(array_filter($lines, fn ($l) => (int) $l['quantity'] > 0));
        throw_if($lines === [], new StockException('Add at least one item to the delivery.'));

        return DB::transaction(function () use ($supplier, $lines, $user, $details, $invoice) {
            $delivery = StockDelivery::create([
                'supplier_id' => $supplier?->id, 'invoice_no' => $details['invoice_no'] ?? null, 'received_on' => $details['received_on'] ?? today(),
                'paid_kobo' => (int) ($details['paid_kobo'] ?? 0), 'notes' => $details['notes'] ?? null, 'received_by' => $user->id,
                'invoice_path' => $invoice?->store('inventory/invoices', 'local'),
            ]);

            $total = 0;
            foreach ($lines as $line) {
                $variant = ItemVariant::findOrFail($line['variant']);
                $cost = (int) $line['unit_cost_kobo'];
                $this->ledger->move($variant, (int) $line['quantity'], 'delivery', $user, ['stock_delivery_id' => $delivery->id, 'unit_cost_kobo' => $cost]);
                // The latest cost becomes the item's cost for new sales and stock value.
                if ($cost > 0 && $cost !== $variant->unit_cost_kobo) {
                    $variant->update(['unit_cost_kobo' => $cost]);
                }
                $total += $cost * (int) $line['quantity'];
            }
            $delivery->update(['total_cost_kobo' => $total, 'paid_kobo' => min($delivery->paid_kobo, $total)]);
            activity()->performedOn($delivery)->causedBy($user)->event('received')->log('Stock delivery received');

            return $delivery;
        });
    }

    public function paySupplier(StockDelivery $delivery, int $amountKobo, User $user): StockDelivery
    {
        throw_if($amountKobo <= 0 || $amountKobo > $delivery->owedKobo(), new StockException('Enter an amount up to what is owed.'));
        $delivery->update(['paid_kobo' => $delivery->paid_kobo + $amountKobo]);
        activity()->performedOn($delivery)->causedBy($user)->event('supplier_paid')->withProperties(['amount_kobo' => $amountKobo])->log('Supplier payment recorded');

        return $delivery;
    }

    /** Damaged or written-off stock. Always with a reason. */
    public function loss(ItemVariant $variant, int $quantity, string $type, User $user, string $reason): void
    {
        throw_unless(in_array($type, ['damage', 'write_off'], true), new StockException('Choose damaged or written off.'));
        throw_if($quantity <= 0, new StockException('Enter how many.'));
        throw_if($quantity > $variant->available(), new StockException('Only '.$variant->available().' of '.$variant->load('item')->name().' are not held for orders.'));
        $this->ledger->move($variant, -$quantity, $type, $user, ['reason' => $reason]);
    }

    /** Start a stocktake: snapshot what the system thinks is on the shelf. */
    public function startCount(User $user, ?string $notes = null): StockCount
    {
        throw_if(StockCount::where('status', 'open')->exists(), new StockException('Finish the stocktake already open first.'));

        return DB::transaction(function () use ($user, $notes) {
            $count = StockCount::create(['status' => 'open', 'notes' => $notes, 'started_by' => $user->id]);
            foreach (ItemVariant::where('is_active', true)->get() as $variant) {
                StockCountLine::create(['stock_count_id' => $count->id, 'item_variant_id' => $variant->id, 'expected' => $variant->on_hand]);
            }

            return $count;
        });
    }

    /** Close: each difference becomes a stocktake adjustment, recorded as a movement. */
    public function closeCount(StockCount $count, User $user): StockCount
    {
        throw_unless($count->status === 'open', new StockException('This stocktake is already closed.'));

        return DB::transaction(function () use ($count, $user) {
            foreach ($count->lines()->with('variant')->whereNotNull('counted')->get() as $line) {
                // The difference between shelf and system at the time of the count;
                // sales since then were recorded separately, so they cancel out.
                $difference = $line->counted - $line->expected;
                if ($difference !== 0) {
                    $this->ledger->move($line->variant, $difference, 'count', $user, ['stock_count_id' => $count->id, 'reason' => 'Stocktake']);
                }
            }
            $count->update(['status' => 'closed', 'closed_by' => $user->id, 'closed_at' => now()]);

            return $count;
        });
    }
}
