<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\ClassBookList;
use App\Models\Guardian;
use App\Models\InventoryItem;
use App\Models\ItemVariant;
use App\Models\StoreOrder;
use App\Models\Student;
use App\Models\Term;
use App\Services\Inventory\SchoolStore;
use App\Services\Inventory\StockException;
use App\Services\Payments\Paystack;
use App\Support\Qr;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * The school store for parents: items for their child's class (the book
 * list first), a cart, and three ways to pay: online, at pickup, or on
 * the fees invoice (the bursar decides). A paid order gets a pickup code.
 */
class StoreController extends Controller
{
    /** @return Collection<int, Guardian> */
    private function guardians(Request $request): Collection
    {
        return Guardian::where('user_id', $request->user()->id)->get();
    }

    /** @return Collection<int, Student> */
    private function children(Request $request): Collection
    {
        return Student::with('currentEnrollment.classArm.schoolClass')->whereHas('guardians', fn ($q) => $q->whereIn('guardians.id', $this->guardians($request)->pluck('id')))
            ->where('status', 'active')->orderBy('first_name')->get();
    }

    private function ownOrder(Request $request, StoreOrder $order): StoreOrder
    {
        $mine = $order->guardian_id && $this->guardians($request)->contains('id', $order->guardian_id);
        abort_unless($mine || ($order->student_id && $this->children($request)->contains('id', $order->student_id)), 404);

        return $order;
    }

    public function index(Request $request): View
    {
        $children = $this->children($request);
        $child = $children->firstWhere('ulid', $request->query('child')) ?? $children->first();
        $classId = $child?->currentEnrollment?->classArm?->school_class_id;
        $term = Term::current();

        $items = InventoryItem::with(['category', 'variants' => fn ($q) => $q->where('is_active', true)])->where('is_active', true)->where('sold_in_store', true)
            ->orderBy('name')->get()
            ->map(function ($item) use ($classId) {
                // Class-specific variants show only for the child's class.
                $item->setRelation('variants', $item->variants->filter(fn ($v) => ! $v->school_class_id || $v->school_class_id === $classId)->values());

                return $item;
            })->filter(fn ($item) => $item->variants->isNotEmpty());

        $bookList = $classId && $term ? ClassBookList::where(['term_id' => $term->id, 'school_class_id' => $classId])->get()->keyBy('inventory_item_id') : collect();

        return view('portal.store', [
            'children' => $children, 'child' => $child, 'bookList' => $bookList,
            'listed' => $items->filter(fn ($i) => $bookList->has($i->id))->values(),
            'others' => $items->reject(fn ($i) => $bookList->has($i->id))->groupBy(fn ($i) => $i->category->name),
            'orders' => StoreOrder::with('student')->where(fn ($q) => $q->whereIn('guardian_id', $this->guardians($request)->pluck('id'))->orWhereIn('student_id', $children->pluck('id')))
                ->latest('id')->limit(10)->get(),
            'online' => app(CurrentSchool::class)->get()->hasModule('online_payments'),
        ]);
    }

    public function checkout(Request $request, SchoolStore $store): RedirectResponse
    {
        $data = $request->validate([
            'child' => ['required', 'string'], 'method' => ['required', 'in:paystack,cash,invoice'],
            'lines' => ['required', 'array'], 'lines.*' => ['nullable', 'integer', 'min:0', 'max:50'],
        ]);
        $child = $this->children($request)->firstWhere('ulid', $data['child']);
        abort_unless($child, 404);
        $ids = ItemVariant::whereIn('ulid', array_keys($data['lines']))->whereHas('item', fn ($q) => $q->where('sold_in_store', true))->pluck('id', 'ulid');
        $lines = collect($data['lines'])->filter(fn ($q, $u) => $q > 0 && isset($ids[$u]))->mapWithKeys(fn ($q, $u) => [$ids[$u] => (int) $q])->all();
        $guardian = $this->guardians($request)->first(fn ($g) => $child->guardians->contains('id', $g->id)) ?? $this->guardians($request)->first();

        try {
            $order = $store->place($lines, $data['method'], $child, $guardian, $request->user());
        } catch (StockException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        if ($order->payment_method === 'paystack') {
            return $this->startPayment($order);
        }

        return redirect()->route('portal.store.order', $order)->with('status', $order->payment_method === 'invoice'
            ? 'Order placed. The bursar will add it to your school fees; you can collect once it is approved.'
            : 'Order placed and the items are held for '.SchoolStore::PICKUP_HOLD_DAYS.' days. Pay at the school store when you collect.');
    }

    public function show(Request $request, StoreOrder $storeOrder): View
    {
        $this->ownOrder($request, $storeOrder);

        return view('portal.store-order', [
            'order' => $storeOrder->load('items', 'student'),
            'qr' => $storeOrder->isPaid() && $storeOrder->canCollect() ? Qr::dataUri($storeOrder->pickup_code, 200) : null,
        ]);
    }

    public function pay(Request $request, StoreOrder $storeOrder): RedirectResponse
    {
        $this->ownOrder($request, $storeOrder);
        abort_unless($storeOrder->status === 'pending' && $storeOrder->payment_method === 'paystack', 422, 'This order is not waiting for online payment.');

        return $this->startPayment($storeOrder);
    }

    private function startPayment(StoreOrder $order): RedirectResponse
    {
        $school = app(CurrentSchool::class)->get();
        if (! $school->hasModule('online_payments')) {
            return redirect()->route('portal.store.order', $order)->with('error', 'Online payment is not available. Please pay at the school store.');
        }
        $email = $order->guardian?->email ?: $school->email;

        try {
            $init = app(Paystack::class)->initialize($email, $order->total_kobo, $order->reference, route('portal.store.callback'),
                ['school' => $school->slug, 'store_order' => $order->number], $school->setting('paystack_subaccount'));
        } catch (\RuntimeException $e) {
            report($e);

            return redirect()->route('portal.store.order', $order)->with('error', 'Online payment is not available right now. Please try again shortly.');
        }

        return redirect()->away($init['authorization_url']);
    }

    /** Paystack sends the parent back here; we ask Paystack rather than trust the query string. */
    public function callback(Request $request, Paystack $paystack, SchoolStore $store): RedirectResponse
    {
        $order = StoreOrder::where('reference', (string) $request->query('reference', ''))->first();
        abort_unless($order, 404);
        $this->ownOrder($request, $order);

        if (! $order->isPaid()) {
            try {
                $data = $paystack->verify($order->reference);
                if (($data['status'] ?? null) === 'success') {
                    $order = $store->confirmOnline($order->reference, (int) $data['amount'], $data);
                }
            } catch (\RuntimeException $e) {
                report($e);
            }
        }

        return redirect()->route('portal.store.order', $order)->with($order->isPaid() ? 'status' : 'error',
            $order->isPaid() ? 'Payment received. Show the pickup code at the school store.' : 'We could not confirm the payment yet. If you were charged, it will show here shortly.');
    }

    public function cancel(Request $request, StoreOrder $storeOrder, SchoolStore $store): RedirectResponse
    {
        $this->ownOrder($request, $storeOrder);
        try {
            $store->cancel($storeOrder, 'Cancelled by the parent');
        } catch (StockException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('portal.store')->with('status', 'Order cancelled.');
    }
}
