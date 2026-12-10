<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\StoreOrder;
use App\Models\SyncReceipt;
use App\Services\Inventory\SchoolStore;
use App\Services\Inventory\StockException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The pickup desk. The page carries today's collectable orders so the
 * storekeeper can scan codes with no signal; each hand-over is queued on
 * the phone and sent to sync(), which applies it once and refuses a code
 * that has already been used.
 */
class PickupController extends Controller
{
    public function show(): View
    {
        $orders = StoreOrder::with('items', 'student')->whereIn('status', ['reserved', 'paid', 'partly_collected'])->get()
            ->map(fn (StoreOrder $o) => [
                'code' => $o->pickup_code, 'number' => $o->number, 'url' => route('store.orders.show', $o), 'status' => $o->status, 'paid' => $o->isPaid(),
                'student' => $o->student?->fullName(), 'total' => $o->total_kobo,
                'items' => $o->items->map(fn ($i) => ['id' => $i->id, 'name' => $i->description, 'remaining' => $i->remaining(), 'quantity' => $i->quantity])->values(),
            ])->values();

        return view('store.pickup', ['orders' => $orders, 'downloadedAt' => now()]);
    }

    public function sync(Request $request, SchoolStore $store): JsonResponse
    {
        $data = $request->validate([
            'changes' => ['required', 'array', 'max:50'],
            'changes.*.client_id' => ['required', 'string', 'max:64'], 'changes.*.code' => ['required', 'string', 'max:20'],
            'changes.*.quantities' => ['required', 'array'], 'changes.*.payment' => ['nullable', 'in:cash,pos,transfer'],
        ]);

        $results = [];
        foreach ($data['changes'] as $change) {
            $receipt = SyncReceipt::where(['user_id' => $request->user()->id, 'client_id' => $change['client_id']])->first();
            if ($receipt) {
                $results[] = ['client_id' => $change['client_id'], 'outcome' => $receipt->outcome, 'message' => $receipt->message, 'duplicate' => true];

                continue;
            }

            try {
                $order = StoreOrder::where('pickup_code', SchoolStore::normaliseCode($change['code']))->first();
                throw_unless($order, new StockException('No order has the code '.$change['code'].'.'));
                if (! $order->isPaid() && ($change['payment'] ?? null)) {
                    $store->markPaid($order, $change['payment'], $request->user());
                }
                $order = $store->collect($order, array_map('intval', $change['quantities']), $request->user(), $change['client_id']);
                $outcome = ['applied', $order->number.($order->status === 'collected' ? ' collected in full.' : ' partly collected.')];
            } catch (StockException $e) {
                $outcome = ['rejected', $e->getMessage()];
            }

            SyncReceipt::create(['user_id' => $request->user()->id, 'client_id' => $change['client_id'], 'kind' => 'pickup', 'outcome' => $outcome[0], 'message' => $outcome[1]]);
            $results[] = ['client_id' => $change['client_id'], 'outcome' => $outcome[0], 'message' => $outcome[1]];
        }

        return response()->json(['results' => $results]);
    }
}
