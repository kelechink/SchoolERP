<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\ItemVariant;
use App\Models\Staff;
use App\Models\StockCount;
use App\Models\StockDelivery;
use App\Models\StockMovement;
use App\Models\StoreOrder;
use App\Models\Supplier;
use App\Services\Inventory\InventoryApprovals;
use App\Services\Inventory\StockException;
use App\Services\Inventory\StockOperations;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Stock in (deliveries), stock out (losses and issues), stocktakes and the movement ledger. */
class StockController extends Controller
{
    public function __construct(private StockOperations $ops, private InventoryApprovals $approvals) {}

    /** Every stock change, filterable: the numbers on the reports link here. */
    public function movements(Request $request): View
    {
        $tz = config('figureedu.timezone');
        $variant = $request->query('variant') ? ItemVariant::with('item')->where('ulid', $request->query('variant'))->first() : null;
        $delivery = $request->query('delivery') ? StockDelivery::where('ulid', $request->query('delivery'))->first() : null;

        $movements = StockMovement::with('variant.item', 'user', 'department', 'staff', 'order', 'delivery.supplier')
            ->when($variant, fn ($q) => $q->where('item_variant_id', $variant->id))
            ->when($delivery, fn ($q) => $q->where('stock_delivery_id', $delivery->id))
            ->when($request->query('type'), fn ($q, $t) => $q->where('type', $t))
            ->when($request->query('department'), fn ($q, $d) => $q->where('department_id', $d))
            ->when($request->query('from'), fn ($q, $f) => $q->where('created_at', '>=', CarbonImmutable::parse($f, $tz)->startOfDay()->utc()))
            ->when($request->query('to'), fn ($q, $t) => $q->where('created_at', '<=', CarbonImmutable::parse($t, $tz)->endOfDay()->utc()))
            ->latest('id')->paginate(50)->withQueryString();

        return view('inventory.movements', ['movements' => $movements, 'variant' => $variant, 'delivery' => $delivery]);
    }

    public function deliveries(): View
    {
        return view('inventory.deliveries', [
            'deliveries' => StockDelivery::with('supplier', 'receiver')->latest('received_on')->latest('id')->paginate(25),
            'suppliers' => Supplier::orderBy('name')->pluck('name', 'id'), 'variants' => CatalogueController::variantOptions(),
            'departments' => Department::orderBy('name')->pluck('name', 'id'),
            'staff' => Staff::where('status', 'active')->orderBy('last_name')->get()->mapWithKeys(fn ($s) => [$s->id => $s->fullName()]),
        ]);
    }

    /** @return array<int, int> variant id => quantity, from rows of ulid + quantity */
    private function lines(array $rows, bool $withCost = false): array
    {
        $ids = ItemVariant::whereIn('ulid', collect($rows)->pluck('variant')->filter())->pluck('id', 'ulid');
        $out = [];
        foreach ($rows as $row) {
            if (! empty($row['variant']) && isset($ids[$row['variant']]) && (int) ($row['quantity'] ?? 0) > 0) {
                $out[] = ['variant' => $ids[$row['variant']], 'quantity' => (int) $row['quantity'], 'unit_cost_kobo' => $withCost ? Money::toKobo($row['unit_cost'] ?? 0) : 0];
            }
        }

        return $out;
    }

    public function storeDelivery(Request $request): RedirectResponse
    {
        $sid = $request->user()->school_id;
        $data = $request->validate([
            'supplier_id' => ['nullable', Rule::exists('suppliers', 'id')->where('school_id', $sid)],
            'invoice_no' => ['nullable', 'string', 'max:60'], 'received_on' => ['required', 'date', 'before_or_equal:today'],
            'paid' => ['nullable', 'numeric', 'min:0'], 'notes' => ['nullable', 'string', 'max:500'],
            'invoice' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'lines' => ['required', 'array', 'max:30'], 'lines.*.variant' => ['nullable', 'string'],
            'lines.*.quantity' => ['nullable', 'integer', 'min:0', 'max:100000'], 'lines.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
        ]);

        try {
            $this->ops->receive(isset($data['supplier_id']) ? Supplier::find($data['supplier_id']) : null, $this->lines($data['lines'], true), $request->user(),
                ['invoice_no' => $data['invoice_no'] ?? null, 'received_on' => $data['received_on'], 'paid_kobo' => Money::toKobo($data['paid'] ?? 0), 'notes' => $data['notes'] ?? null],
                $request->file('invoice'));
        } catch (StockException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Delivery received and added to stock.');
    }

    public function invoiceFile(StockDelivery $stockDelivery): StreamedResponse
    {
        abort_unless($stockDelivery->invoice_path && Storage::disk('local')->exists($stockDelivery->invoice_path), 404);

        return Storage::disk('local')->download($stockDelivery->invoice_path, 'delivery-'.($stockDelivery->invoice_no ?: $stockDelivery->ulid).'.'.pathinfo($stockDelivery->invoice_path, PATHINFO_EXTENSION));
    }

    public function paySupplier(Request $request, StockDelivery $stockDelivery): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:1']]);
        try {
            $this->ops->paySupplier($stockDelivery, Money::toKobo($data['amount']), $request->user());
        } catch (StockException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Supplier payment recorded.');
    }

    /** Damages and write-offs are recorded at once (with a reason); issues to staff need the bursar. */
    public function stockOut(Request $request): RedirectResponse
    {
        $sid = $request->user()->school_id;
        $data = $request->validate([
            'type' => ['required', 'in:issue,damage,write_off'], 'reason' => ['required', 'string', 'max:255'],
            'department_id' => ['nullable', Rule::exists('departments', 'id')->where('school_id', $sid)],
            'staff_id' => ['nullable', Rule::exists('staff', 'id')->where('school_id', $sid)],
            'lines' => ['required', 'array', 'max:20'], 'lines.*.variant' => ['nullable', 'string'], 'lines.*.quantity' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);
        $lines = $this->lines($data['lines']);

        try {
            if ($data['type'] === 'issue') {
                $req = $this->approvals->issue(collect($lines)->mapWithKeys(fn ($l) => [$l['variant'] => $l['quantity']])->all(),
                    isset($data['department_id']) ? Department::find($data['department_id']) : null, isset($data['staff_id']) ? Staff::find($data['staff_id']) : null,
                    $request->user(), $data['reason']);

                return back()->with('status', $req->status === 'approved' ? 'Issued and taken out of stock.' : 'Sent to the bursar for approval. Stock leaves the store once it is approved.');
            }
            throw_if($lines === [], new StockException('Choose at least one item.'));
            foreach ($lines as $line) {
                $this->ops->loss(ItemVariant::findOrFail($line['variant']), $line['quantity'], $data['type'], $request->user(), $data['reason']);
            }
        } catch (StockException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Recorded.');
    }

    public function counts(): View
    {
        return view('inventory.counts', ['counts' => StockCount::with('starter', 'closer')->withCount('lines')->latest('id')->paginate(20)]);
    }

    public function startCount(Request $request): RedirectResponse
    {
        try {
            $count = $this->ops->startCount($request->user(), $request->input('notes'));
        } catch (StockException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('inventory.counts.show', $count);
    }

    public function showCount(StockCount $stockCount): View
    {
        $lines = $stockCount->lines()->with('variant.item.category')->get()->sortBy(fn ($l) => $l->variant->item->category->sort.'|'.$l->variant->name());

        return view('inventory.count', ['count' => $stockCount, 'lines' => $lines]);
    }

    public function updateCount(Request $request, StockCount $stockCount): RedirectResponse
    {
        abort_unless($stockCount->status === 'open', 422, 'This stocktake is closed.');
        $data = $request->validate(['counted' => ['array'], 'counted.*' => ['nullable', 'integer', 'min:0', 'max:1000000']]);
        foreach ($stockCount->lines as $line) {
            if (array_key_exists($line->id, $data['counted'] ?? [])) {
                $line->update(['counted' => $data['counted'][$line->id]]);
            }
        }

        return back()->with('status', 'Counts saved. Close the stocktake when every shelf is counted.');
    }

    public function closeCount(Request $request, StockCount $stockCount): RedirectResponse
    {
        try {
            $this->ops->closeCount($stockCount, $request->user());
        } catch (StockException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Stocktake closed. Differences were recorded as stocktake adjustments.');
    }

    /** Uncollected-order count for the nav. */
    public static function uncollected(): int
    {
        return StoreOrder::uncollected()->count();
    }
}
