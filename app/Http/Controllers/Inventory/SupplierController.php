<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\StockDelivery;
use App\Models\StockMovement;
use App\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

/**
 * The school's vendors: what each has supplied, what the school has paid
 * them and what is still owed, with each delivery and payment.
 */
class SupplierController extends Controller
{
    public function index(): View
    {
        $suppliers = Supplier::withCount('deliveries')
            ->withSum('deliveries as supplied_kobo', 'total_cost_kobo')
            ->withSum('deliveries as paid_kobo', 'paid_kobo')
            ->withMax('deliveries as last_delivery', 'received_on')
            ->orderBy('name')->get();

        return view('inventory.suppliers', [
            'suppliers' => $suppliers,
            'totals' => [
                'supplied' => (int) $suppliers->sum('supplied_kobo'),
                'paid' => (int) $suppliers->sum('paid_kobo'),
                'owing' => $suppliers->filter(fn ($s) => $s->supplied_kobo > $s->paid_kobo)->count(),
            ],
        ]);
    }

    public function show(Supplier $supplier): View
    {
        $deliveries = $supplier->deliveries()->with('receiver')->latest('received_on')->latest('id')->get();
        $items = StockMovement::with('variant.item')->where('type', 'delivery')->whereIn('stock_delivery_id', $deliveries->pluck('id'))->get()
            ->groupBy('item_variant_id')
            ->map(fn ($ms) => ['name' => $ms->first()->variant?->name() ?? '–', 'quantity' => (int) $ms->sum('quantity'),
                'cost_kobo' => (int) $ms->sum(fn ($m) => $m->quantity * (int) $m->unit_cost_kobo)])
            ->sortByDesc('cost_kobo')->values();
        $payments = Activity::where(['subject_type' => (new StockDelivery)->getMorphClass(), 'event' => 'supplier_paid'])
            ->whereIn('subject_id', $deliveries->pluck('id'))->with('causer')->latest()->get();

        return view('inventory.supplier', compact('supplier', 'deliveries', 'items', 'payments'));
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($request->validate(['name' => ['required', 'string', 'max:150'], 'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'], 'notes' => ['nullable', 'string', 'max:500']]));

        return back()->with('status', 'Supplier updated.');
    }
}
