<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\InventoryRequest;
use App\Models\ItemVariant;
use App\Models\StoreOrder;
use App\Models\Student;
use App\Services\Inventory\InventoryApprovals;
use App\Services\Inventory\SchoolStore;
use App\Services\Inventory\StockException;
use App\Support\Qr;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Store orders for staff: the list, one order, payment at pickup, handing over, refunds and counter sales. */
class OrderController extends Controller
{
    public function __construct(private SchoolStore $store) {}

    private function canSee(Request $request): void
    {
        abort_unless($request->user()->canAny(['inventory.view', 'store.pickup']), 403);
    }

    public function index(Request $request): View
    {
        $this->canSee($request);
        $status = $request->query('status', 'open');
        $orders = StoreOrder::with('student', 'items')
            ->when($status === 'open', fn ($q) => $q->whereIn('status', ['reserved', 'paid', 'partly_collected']))
            ->when($status === 'holding', fn ($q) => $q->whereIn('status', StoreOrder::HOLDING)
                ->when($request->query('variant'), fn ($w, $v) => $w->whereHas('items', fn ($i) => $i->whereIn('item_variant_id', ItemVariant::where('ulid', $v)->pluck('id')))))
            ->when($status === 'uncollected', fn ($q) => $q->uncollected()->where('paid_at', '<', now()->subDays(14)))
            ->when(array_key_exists($status, StoreOrder::STATUSES), fn ($q) => $q->where('status', $status))
            ->when($request->query('q'), function ($q, $s) {
                $code = SchoolStore::normaliseCode($s);
                $q->where(fn ($w) => $w->where('pickup_code', $code)->orWhere('number', 'like', "%{$s}%")
                    ->orWhereHas('student', fn ($st) => $st->where('first_name', 'like', "%{$s}%")->orWhere('last_name', 'like', "%{$s}%")));
            })
            ->latest('id')->paginate(30)->withQueryString();

        return view('store.orders', ['orders' => $orders, 'status' => $status]);
    }

    public function show(Request $request, StoreOrder $storeOrder): View
    {
        $this->canSee($request);

        return view('store.order', [
            'order' => $storeOrder->load('items.variant', 'student', 'guardian', 'pickups.user', 'recorder'),
            'qr' => Qr::dataUri($storeOrder->pickup_code, 160),
            'requests' => InventoryRequest::with('requester', 'decider')->where('store_order_id', $storeOrder->id)->latest('id')->get(),
        ]);
    }

    public function recordPayment(Request $request, StoreOrder $storeOrder): RedirectResponse
    {
        $data = $request->validate(['method' => ['required', 'in:cash,pos,transfer']]);
        abort_unless(in_array($storeOrder->status, ['reserved', 'cancelled'], true) && ! $storeOrder->isPaid(), 422, 'This order cannot take a payment now.');
        try {
            $this->store->markPaid($storeOrder, $data['method'], $request->user());
        } catch (StockException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Payment recorded. Hand the items over below.');
    }

    public function collect(Request $request, StoreOrder $storeOrder): RedirectResponse
    {
        $data = $request->validate(['quantities' => ['required', 'array'], 'quantities.*' => ['nullable', 'integer', 'min:0']]);
        try {
            $order = $this->store->collect($storeOrder, array_map('intval', $data['quantities']), $request->user());
        } catch (StockException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $order->status === 'collected' ? 'Handed over in full.' : 'Handed over. The rest stays on the order to collect later.');
    }

    public function cancel(Request $request, StoreOrder $storeOrder): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        try {
            $this->store->cancel($storeOrder, $data['reason']);
        } catch (StockException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Order cancelled and its stock released.');
    }

    public function refund(Request $request, StoreOrder $storeOrder, InventoryApprovals $approvals): RedirectResponse
    {
        abort_unless($request->user()->canAny(['store.pickup', 'inventory.manage', 'inventory.approve']), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255'], 'returned' => ['boolean']]);
        try {
            $req = $approvals->refund($storeOrder, $request->user(), $data['reason'], $request->boolean('returned'));
        } catch (StockException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $req->status === 'approved' ? 'Refunded. Pay the parent back and keep the record.' : 'Refund sent to the bursar for approval.');
    }

    public function counter(): View
    {
        return view('store.counter', [
            'variants' => ItemVariant::with('item')->where('is_active', true)->whereHas('item', fn ($q) => $q->where('is_active', true)->where('sold_in_store', true))
                ->get()->sortBy(fn ($v) => $v->name())->values(),
        ]);
    }

    public function counterSale(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'method' => ['required', 'in:cash,pos,transfer'], 'student' => ['nullable', 'string', 'max:40'],
            'lines' => ['required', 'array'], 'lines.*' => ['nullable', 'integer', 'min:0', 'max:50'],
        ]);
        $student = null;
        if (filled($data['student'] ?? null)) {
            $student = Student::where('admission_no', $data['student'])->first();
            if (! $student) {
                return back()->withInput()->with('error', 'No student with admission number '.$data['student'].'.');
            }
        }
        $ids = ItemVariant::whereIn('ulid', array_keys($data['lines']))->pluck('id', 'ulid');
        $lines = collect($data['lines'])->filter(fn ($q, $u) => $q > 0 && isset($ids[$u]))->mapWithKeys(fn ($q, $u) => [$ids[$u] => (int) $q])->all();

        try {
            $order = $this->store->counterSale($lines, $data['method'], $student, $request->user());
        } catch (StockException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('store.orders.show', $order)->with('status', 'Sale recorded and handed over.');
    }
}
