<?php

namespace Database\Seeders;

use App\Models\ClassBookList;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\ItemVariant;
use App\Models\SchoolClass;
use App\Models\StoreOrder;
use App\Models\Supplier;
use App\Models\Term;
use App\Models\User;
use App\Services\Inventory\InventoryApprovals;
use App\Services\Inventory\SchoolStore;
use App\Services\Inventory\StockLedger;
use App\Services\Inventory\StockOperations;
use Illuminate\Database\Seeder;

/**
 * Milestone 8 demo: textbooks for JSS 1 to 3 with book lists, uniforms in
 * sizes, sportswear, stationery and consumables; a delivery with money
 * still owed; parent orders in every state; counter sales today; a chalk
 * issue, a damage and a price change waiting for the bursar. Runs inside
 * the demo school's context.
 */
class StoreDemoSeeder extends Seeder
{
    public function run(): void
    {
        mt_srand(808);
        $keeper = User::where('email', 'hassan.garba@demo.test')->firstOrFail();
        $bursar = User::where('email', 'bursar@demo.test')->firstOrFail();
        $ledger = app(StockLedger::class);
        $term = Term::current();
        InventoryCategory::ensureDefaults();
        $cat = InventoryCategory::pluck('id', 'name');

        $variant = function (string $category, string $name, string $label, int $cost, int $price, int $stock, int $reorder, ?int $class = null, string $location = 'Store room') use ($cat, $ledger, $keeper) {
            $item = InventoryItem::firstOrCreate(['name' => $name], ['inventory_category_id' => $cat[$category], 'sold_in_store' => $category !== 'Utilities and consumables']);
            $v = $item->variants()->create(['label' => $label, 'school_class_id' => $class, 'unit_cost_kobo' => $cost * 100, 'price_kobo' => $price * 100,
                'reorder_level' => $reorder, 'location' => $location, 'sku' => strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 4)).'-'.mt_rand(1000, 9999)]);
            $stock > 0 && $ledger->move($v, $stock, 'opening', $keeper, ['reason' => 'Opening stock']);

            return $v;
        };

        // Textbooks per JSS class, with the term's book list.
        $books = [];
        foreach (['JSS 1', 'JSS 2', 'JSS 3'] as $i => $className) {
            $class = SchoolClass::where('name', $className)->first();
            if (! $class) {
                continue;
            }
            $level = $i + 1;
            foreach ([['New General Mathematics', 3200, 4200], ['Intensive English', 2800, 3800], ['Basic Science', 2600, 3500], ['Civic Education', 1800, 2500]] as $j => [$title, $cost, $price]) {
                $stock = [24, 30, 3, 18][$j] + $level * 2;
                $books[$className][] = $v = $variant('Textbooks', "{$title} for JSS {$level}", 'Standard', $cost, $price, $stock, 10, $class->id, 'Shelf B'.$level);
                ClassBookList::create(['term_id' => $term->id, 'school_class_id' => $class->id, 'inventory_item_id' => $v->inventory_item_id, 'quantity' => 1, 'is_required' => $j < 3]);
            }
        }

        $uniforms = [];
        foreach (['Size 8', 'Size 10', 'Size 12', 'Size 14'] as $k => $size) {
            $uniforms[] = $variant('Uniforms', 'School shirt (white)', $size, 3500, 5000, [12, 20, 15, 2][$k], 5, null, 'Rail 1');
            $variant('Uniforms', 'School trousers/skirt (green)', $size, 4000, 5500, [10, 14, 12, 6][$k], 5, null, 'Rail 2');
        }
        $variant('Sportswear', 'House T-shirt', 'Medium', 2500, 3500, 40, 10, null, 'Rail 3');
        $variant('Sportswear', 'Sports shorts', 'Medium', 2000, 3000, 0, 8, null, 'Rail 3');
        $variant('Stationery', '40-leaf exercise book', 'Pack of 10', 1800, 2500, 60, 15, null, 'Shelf A');
        $variant('Stationery', 'Mathematical set', 'Standard', 1200, 1800, 25, 10, null, 'Shelf A');
        $chalk = $variant('Utilities and consumables', 'White chalk', 'Box of 100', 900, 0, 50, 15, null, 'Cupboard 1');
        $variant('Utilities and consumables', 'Liquid soap', '5 litres', 4500, 0, 8, 4, null, 'Cupboard 2');

        // A delivery from a supplier, part paid.
        $supplier = Supplier::create(['name' => 'Learn Africa Plc (Abuja depot)', 'phone' => '08090000001']);
        Supplier::create(['name' => 'Uniform House Wuse', 'phone' => '08090000002']);
        app(StockOperations::class)->receive($supplier, collect($books)->flatten()->take(4)->map(fn ($v) => ['variant' => $v->id, 'quantity' => 20, 'unit_cost_kobo' => $v->unit_cost_kobo])->all(),
            $keeper, ['invoice_no' => 'LA-2026-0412', 'received_on' => today()->subDays(20), 'paid_kobo' => 10_000_000]);

        // Parent orders: paid and waiting, collected, partly collected, reserved for pay at pickup.
        $store = app(SchoolStore::class);
        $jss1 = Enrollment::with('student')->where('academic_session_id', $term->academic_session_id)
            ->whereHas('classArm.schoolClass', fn ($q) => $q->where('name', 'JSS 1'))->take(6)->get()->pluck('student');
        foreach ($jss1 as $n => $student) {
            $guardian = $student->guardians()->first();
            $lines = collect($books['JSS 1'] ?? [])->take(3)->mapWithKeys(fn ($v) => [$v->id => 1])->all() + [$uniforms[$n % 3]->id => 2];
            $order = $store->place($lines, $n === 5 ? 'cash' : 'paystack', $student, $guardian instanceof Guardian ? $guardian : null, $guardian?->user);
            if ($n < 5) {
                $store->markPaid($order, 'paystack', null, ['reference' => $order->reference, 'channel' => 'card'], notify: false);
            }
            if (in_array($n, [0, 1], true)) {
                $store->collect($order, $order->items->mapWithKeys(fn ($i) => [$i->id => $i->quantity])->all(), $keeper, notify: false);
            } elseif ($n === 2) {
                $store->collect($order, [$order->items->first()->id => 1], $keeper, notify: false);
            }
            $order->forceFill(['created_at' => now()->subDays(20 - $n * 3)])->save();
            if ($n === 3) {
                $order->forceFill(['paid_at' => now()->subDays(17)])->save(); // shows as uncollected after 14 days
            }
        }

        // Counter sales today.
        foreach ([[$uniforms[1]->id => 1], [ItemVariant::whereHas('item', fn ($q) => $q->where('name', '40-leaf exercise book'))->value('id') => 2]] as $i => $lines) {
            $store->counterSale($lines, $i ? 'pos' : 'cash', null, $keeper);
        }

        // Chalk issued to a department, a damaged shirt, and a price change waiting for the bursar.
        app(InventoryApprovals::class)->issue([$chalk->id => 6], Department::where('name', 'Sciences')->first() ?? Department::first(), null, $bursar, 'Chalk for the term');
        app(StockOperations::class)->loss($uniforms[0], 1, 'damage', $keeper, 'Stained in the store');
        app(InventoryApprovals::class)->changePrice($uniforms[3], 5500 * 100, 3800 * 100, $keeper, 'Supplier raised the price of size 14');

        StoreOrder::query()->update(['updated_at' => now()]);
    }
}
