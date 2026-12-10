<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\ClassBookList;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryRequest;
use App\Models\ItemVariant;
use App\Models\SchoolClass;
use App\Models\Supplier;
use App\Models\Term;
use App\Services\Inventory\InventoryApprovals;
use App\Services\Inventory\InventoryReports;
use App\Services\Inventory\StockException;
use App\Services\Inventory\StockLedger;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Items and their variants, categories, suppliers and class book lists. */
class CatalogueController extends Controller
{
    public function __construct(private StockLedger $ledger, private InventoryApprovals $approvals) {}

    public function index(Request $request): View
    {
        InventoryCategory::ensureDefaults();
        $items = InventoryItem::with('category', 'variants')
            ->when($request->query('category'), fn ($q, $c) => $q->where('inventory_category_id', $c))
            ->when($request->query('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhereHas('variants', fn ($v) => $v->where('sku', $s))))
            ->orderBy('name')->paginate(40)->withQueryString();

        return view('inventory.items', [
            'items' => $items, 'categories' => InventoryCategory::orderBy('sort')->get(), 'suppliers' => Supplier::orderBy('name')->get(),
            'classes' => InventoryReports::classes(),
        ]);
    }

    public function show(InventoryItem $inventoryItem): View
    {
        return view('inventory.item', [
            'item' => $inventoryItem->load('category', 'variants.schoolClass'),
            'categories' => InventoryCategory::orderBy('sort')->pluck('name', 'id'), 'classes' => InventoryReports::classes(),
            'pendingPrices' => InventoryRequest::with('requester')->where(['kind' => 'price', 'status' => 'pending'])
                ->whereIn('item_variant_id', $inventoryItem->variants->pluck('id'))->get()->keyBy('item_variant_id'),
        ]);
    }

    private function variantRules(?ItemVariant $variant = null): array
    {
        $sid = auth()->user()->school_id;

        return [
            'label' => ['nullable', 'string', 'max:80'],
            'school_class_id' => ['nullable', Rule::exists('school_classes', 'id')->where('school_id', $sid)],
            'sku' => ['nullable', 'string', 'max:50', Rule::unique('item_variants', 'sku')->where('school_id', $sid)->ignore($variant?->id)],
            'unit_cost' => ['required', 'numeric', 'min:0'], 'price' => ['required', 'numeric', 'min:0'],
            'reorder_level' => ['nullable', 'integer', 'min:0', 'max:100000'], 'location' => ['nullable', 'string', 'max:80'],
        ];
    }

    private function variantData(array $data): array
    {
        return [
            'label' => ($data['label'] ?? null) ?: 'Standard', 'school_class_id' => $data['school_class_id'] ?? null, 'sku' => ($data['sku'] ?? null) ?: null,
            'reorder_level' => (int) ($data['reorder_level'] ?? 0), 'location' => $data['location'] ?? null,
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $sid = $request->user()->school_id;
        $data = $request->validate([
            'inventory_category_id' => ['required', Rule::exists('inventory_categories', 'id')->where('school_id', $sid)],
            'name' => ['required', 'string', 'max:150'], 'description' => ['nullable', 'string', 'max:500'],
            'sold_in_store' => ['boolean'], 'photo' => ['nullable', 'image', 'max:2048'],
            'opening_stock' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ] + $this->variantRules());

        $item = DB::transaction(function () use ($request, $data) {
            $item = InventoryItem::create([
                'inventory_category_id' => $data['inventory_category_id'], 'name' => $data['name'], 'description' => $data['description'] ?? null,
                'sold_in_store' => $request->boolean('sold_in_store'), 'photo_path' => $request->file('photo')?->store('inventory/photos', 'local'),
            ]);
            $this->createVariant($item, $data, $request);

            return $item;
        });

        return redirect()->route('inventory.items.show', $item)->with('status', 'Item added.');
    }

    public function update(Request $request, InventoryItem $inventoryItem): RedirectResponse
    {
        $sid = $request->user()->school_id;
        $data = $request->validate([
            'inventory_category_id' => ['required', Rule::exists('inventory_categories', 'id')->where('school_id', $sid)],
            'name' => ['required', 'string', 'max:150'], 'description' => ['nullable', 'string', 'max:500'],
            'sold_in_store' => ['boolean'], 'is_active' => ['boolean'], 'photo' => ['nullable', 'image', 'max:2048'],
        ]);
        $inventoryItem->update([
            'inventory_category_id' => $data['inventory_category_id'], 'name' => $data['name'], 'description' => $data['description'] ?? null,
            'sold_in_store' => $request->boolean('sold_in_store'), 'is_active' => $request->boolean('is_active'),
        ] + ($request->hasFile('photo') ? ['photo_path' => $request->file('photo')->store('inventory/photos', 'local')] : []));

        return back()->with('status', 'Saved.');
    }

    public function storeVariant(Request $request, InventoryItem $inventoryItem): RedirectResponse
    {
        $data = $request->validate($this->variantRules() + ['opening_stock' => ['nullable', 'integer', 'min:0', 'max:100000']]);
        $this->createVariant($inventoryItem, $data, $request);

        return back()->with('status', 'Variant added.');
    }

    private function createVariant(InventoryItem $item, array $data, Request $request): ItemVariant
    {
        $variant = $item->variants()->create($this->variantData($data) + [
            'unit_cost_kobo' => Money::toKobo($data['unit_cost']), 'price_kobo' => Money::toKobo($data['price']),
        ]);
        if (($qty = (int) ($data['opening_stock'] ?? 0)) > 0) {
            $this->ledger->move($variant, $qty, 'opening', $request->user(), ['reason' => 'Opening stock']);
        }

        return $variant;
    }

    /** Price and cost changes go to the bursar unless the person can approve them. */
    public function updateVariant(Request $request, ItemVariant $itemVariant): RedirectResponse
    {
        $data = $request->validate($this->variantRules($itemVariant) + ['is_active' => ['boolean'], 'reason' => ['nullable', 'string', 'max:255']]);
        $itemVariant->update($this->variantData($data) + ['is_active' => $request->boolean('is_active')]);

        $price = Money::toKobo($data['price']);
        $cost = Money::toKobo($data['unit_cost']);
        $message = 'Saved.';
        if ($price !== $itemVariant->price_kobo || $cost !== $itemVariant->unit_cost_kobo) {
            $req = $this->approvals->changePrice($itemVariant, $price, $cost, $request->user(), $data['reason'] ?? null);
            $message = $req->status === 'approved' ? 'Saved. The new price applies from now.' : 'Saved. The price change is waiting for the bursar\'s approval.';
        }

        return back()->with('status', $message);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $sid = $request->user()->school_id;
        $data = $request->validate(['name' => ['required', 'string', 'max:80', Rule::unique('inventory_categories')->where('school_id', $sid)], 'is_consumable' => ['boolean']]);
        InventoryCategory::create(['name' => $data['name'], 'is_consumable' => $request->boolean('is_consumable'), 'sort' => 100]);

        return back()->with('status', 'Category added.');
    }

    public function storeSupplier(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'], 'notes' => ['nullable', 'string', 'max:500']]);
        Supplier::create($data);

        return back()->with('status', 'Supplier added.');
    }

    public function bookLists(Request $request): View
    {
        $term = Term::current();
        $classes = SchoolClass::orderBy('level')->get();
        $class = $classes->firstWhere('id', (int) $request->query('class')) ?? $classes->first();

        return view('inventory.book-lists', [
            'term' => $term, 'classes' => $classes, 'class' => $class,
            'entries' => $term && $class ? ClassBookList::with('item.variants')->where(['term_id' => $term->id, 'school_class_id' => $class->id])->get() : collect(),
            'availability' => $class ? (new InventoryReports(['class' => $class->id]))->bookRows()->keyBy(fn ($r) => $r['item']->id) : collect(),
            'items' => InventoryItem::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function storeBookList(Request $request): RedirectResponse
    {
        $sid = $request->user()->school_id;
        $data = $request->validate([
            'school_class_id' => ['required', Rule::exists('school_classes', 'id')->where('school_id', $sid)],
            'inventory_item_id' => ['required', Rule::exists('inventory_items', 'id')->where('school_id', $sid)],
            'quantity' => ['required', 'integer', 'min:1', 'max:20'], 'is_required' => ['boolean'],
        ]);
        $term = Term::current();
        abort_unless($term, 422, 'Set the current term first.');
        ClassBookList::updateOrCreate(['term_id' => $term->id, 'school_class_id' => $data['school_class_id'], 'inventory_item_id' => $data['inventory_item_id']],
            ['quantity' => $data['quantity'], 'is_required' => $request->boolean('is_required', true)]);

        return redirect()->route('inventory.book-lists', ['class' => $data['school_class_id']])->with('status', 'Added to the book list.');
    }

    public function destroyBookList(ClassBookList $bookList): RedirectResponse
    {
        $bookList->delete();

        return back()->with('status', 'Removed from the book list.');
    }

    /** Variant choices for forms: ulid => "Item (label) — on hand". */
    public static function variantOptions(bool $withStock = true): array
    {
        return ItemVariant::with('item')->where('is_active', true)->get()->sortBy(fn ($v) => $v->name())
            ->mapWithKeys(fn ($v) => [$v->ulid => $v->name().($withStock ? ' · '.$v->on_hand.' in stock' : '')])->all();
    }

    protected function fail(StockException $e): RedirectResponse
    {
        return back()->withInput()->with('error', $e->getMessage());
    }
}
