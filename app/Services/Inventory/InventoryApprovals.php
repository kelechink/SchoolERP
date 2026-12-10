<?php

namespace App\Services\Inventory;

use App\Models\Department;
use App\Models\InventoryRequest;
use App\Models\ItemVariant;
use App\Models\Staff;
use App\Models\StoreOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Price changes, refunds and issues to staff need the bursar (anyone with
 * inventory.approve). When an approver makes the change themselves it is
 * applied at once and still recorded as an approved request.
 */
class InventoryApprovals
{
    public function __construct(private StockLedger $ledger, private SchoolStore $store) {}

    /** @param array<string, mixed> $attributes */
    public function open(string $kind, ?User $user, array $attributes, ?string $reason = null): InventoryRequest
    {
        return InventoryRequest::create($attributes + [
            'kind' => $kind, 'status' => 'pending', 'payload' => [], 'reason' => $reason,
            'requested_by' => $user?->id ?? $this->fallbackRequester(),
        ]);
    }

    public function changePrice(ItemVariant $variant, int $priceKobo, int $costKobo, User $user, ?string $reason): InventoryRequest
    {
        $request = $this->open('price', $user, ['item_variant_id' => $variant->id, 'payload' => [
            'price_kobo' => $priceKobo, 'unit_cost_kobo' => $costKobo, 'old_price_kobo' => $variant->price_kobo, 'old_cost_kobo' => $variant->unit_cost_kobo,
        ]], $reason);

        return $user->can('inventory.approve') ? $this->decide($request, true, $user) : $request;
    }

    /** @param array<int, int> $lines variant id => quantity */
    public function issue(array $lines, ?Department $department, ?Staff $staff, User $user, string $reason): InventoryRequest
    {
        $lines = array_filter(array_map('intval', $lines), fn ($q) => $q > 0);
        throw_if($lines === [], new StockException('Choose at least one item to issue.'));
        throw_if(! $department && ! $staff, new StockException('Choose the department or staff member receiving the items.'));
        foreach ($lines as $id => $qty) {
            $variant = ItemVariant::with('item')->findOrFail($id);
            throw_if($variant->available() < $qty, new StockException('Only '.$variant->available().' of '.$variant->name().' available.'));
        }

        $request = $this->open('issue', $user, ['department_id' => $department?->id, 'staff_id' => $staff?->id,
            'payload' => ['lines' => collect($lines)->map(fn ($q, $id) => ['variant' => $id, 'quantity' => $q])->values()->all()]], $reason);

        return $user->can('inventory.approve') ? $this->decide($request, true, $user) : $request;
    }

    public function refund(StoreOrder $order, User $user, string $reason, bool $itemsReturned): InventoryRequest
    {
        throw_unless($order->isPaid() && $order->status !== 'refunded', new StockException('Only a paid order can be refunded.'));
        throw_if($order->payment_method === 'invoice', new StockException('This order is on the fees invoice: adjust the invoice instead.'));
        throw_if(InventoryRequest::where(['store_order_id' => $order->id, 'kind' => 'refund', 'status' => 'pending'])->exists(),
            new StockException('A refund for this order is already waiting for approval.'));

        $request = $this->open('refund', $user, ['store_order_id' => $order->id, 'payload' => ['returned' => $itemsReturned, 'total_kobo' => $order->total_kobo]], $reason);

        return $user->can('inventory.approve') ? $this->decide($request, true, $user) : $request;
    }

    public function decide(InventoryRequest $request, bool $approve, User $user, ?string $note = null): InventoryRequest
    {
        throw_unless($user->can('inventory.approve'), new StockException('Only the bursar can approve this.'));

        return DB::transaction(function () use ($request, $approve, $user, $note) {
            $request = InventoryRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            throw_unless($request->status === 'pending', new StockException('This request was already decided.'));

            if ($approve) {
                $this->apply($request, $user);
            } elseif ($request->kind === 'invoice' && $request->order && in_array($request->order->status, ['pending', 'reserved'], true)) {
                // Declined: the order stays reserved for pay at pickup until its hold runs out.
                $request->order->update(['payment_method' => 'cash']);
            }

            $request->update(['status' => $approve ? 'approved' : 'declined', 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $note]);
            activity()->performedOn($request)->causedBy($user)->event($approve ? 'approved' : 'declined')
                ->withProperties(['kind' => $request->kind, 'payload' => $request->payload])->log(InventoryRequest::KINDS[$request->kind].($approve ? ' approved' : ' declined'));

            return $request;
        });
    }

    private function apply(InventoryRequest $request, User $user): void
    {
        $payload = $request->payload;
        match ($request->kind) {
            'price' => $request->variant->update(['price_kobo' => $payload['price_kobo'], 'unit_cost_kobo' => $payload['unit_cost_kobo']]),
            'refund' => $this->store->refund($request->order, $user, (bool) ($payload['returned'] ?? false), $request->id),
            'invoice' => $this->store->chargeToInvoice($request->order, $user),
            'issue' => collect($payload['lines'])->each(fn ($line) => $this->ledger->move(ItemVariant::findOrFail($line['variant']), -(int) $line['quantity'], 'issue', $user, [
                'inventory_request_id' => $request->id, 'department_id' => $request->department_id, 'staff_id' => $request->staff_id,
                'reason' => $request->reason,
            ])),
        };
    }

    private function fallbackRequester(): int
    {
        throw new StockException('A request needs the person making it.');
    }
}
