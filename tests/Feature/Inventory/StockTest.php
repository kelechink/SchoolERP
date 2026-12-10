<?php

namespace Tests\Feature\Inventory;

use App\Models\Department;
use App\Models\InventoryRequest;
use App\Models\ItemVariant;
use App\Models\StockCount;
use App\Models\StockDelivery;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Services\Inventory\InventoryReports;
use App\Services\Inventory\StockException;
use App\Services\Inventory\StockLedger;
use App\Services\Inventory\StockOperations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockTest extends TestCase
{
    use InventoryFixture, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildStore();
    }

    public function test_stock_can_never_go_negative(): void
    {
        try {
            app(StockLedger::class)->move($this->maths, -11, 'damage', $this->storekeeper);
            $this->fail('Expected a stock error.');
        } catch (StockException $e) {
            $this->assertStringContainsString('Only 10', $e->getMessage());
        }
        $this->assertSame(10, $this->fresh($this->maths)->on_hand);

        // Through the screen too: more damaged than held is refused.
        $this->actingAs($this->storekeeper)->post(route('inventory.stock-out'), [
            'type' => 'damage', 'reason' => 'Rain', 'lines' => [['variant' => $this->shirt->ulid, 'quantity' => 6]],
        ])->assertSessionHas('error');
        $this->assertSame(5, $this->fresh($this->shirt)->on_hand);
    }

    public function test_every_stock_change_has_a_movement_and_a_user(): void
    {
        $supplier = $this->inSchool($this->school, fn () => Supplier::create(['name' => 'Learn Africa']));
        $this->actingAs($this->storekeeper)->post(route('inventory.deliveries.store'), [
            'supplier_id' => $supplier->id, 'invoice_no' => 'LA-77', 'received_on' => today()->toDateString(), 'paid' => '20000',
            'lines' => [['variant' => $this->maths->ulid, 'quantity' => 20, 'unit_cost' => '3100']],
        ])->assertSessionHas('status');
        $this->actingAs($this->storekeeper)->post(route('inventory.stock-out'), [
            'type' => 'write_off', 'reason' => 'Torn', 'lines' => [['variant' => $this->maths->ulid, 'quantity' => 2]],
        ])->assertSessionHas('status');

        $this->inSchool($this->school, function () {
            $delivery = StockDelivery::sole();
            $this->assertSame(6_200_000, $delivery->total_cost_kobo);
            $this->assertSame(4_200_000, $delivery->owedKobo());
            $this->assertSame(310_000, $this->maths->fresh()->unit_cost_kobo, 'latest cost becomes the item cost');

            foreach (ItemVariant::all() as $variant) {
                $this->assertSame($variant->on_hand, (int) StockMovement::where('item_variant_id', $variant->id)->sum('quantity'));
            }
            $this->assertSame(0, StockMovement::whereNull('user_id')->count());
            $this->assertSame(28, $this->maths->fresh()->on_hand);
        });
    }

    public function test_storekeeper_cannot_pay_suppliers_but_the_bursar_can(): void
    {
        $delivery = $this->inSchool($this->school, fn () => app(StockOperations::class)
            ->receive(null, [['variant' => $this->shirt->id, 'quantity' => 4, 'unit_cost_kobo' => 450_000]], $this->storekeeper));

        $this->actingAs($this->storekeeper)->post(route('inventory.deliveries.pay', $delivery), ['amount' => '1000'])->assertForbidden();
        $this->actingAs($this->bursar)->post(route('inventory.deliveries.pay', $delivery), ['amount' => '18000'])->assertSessionHas('status');
        $this->assertSame(0, $this->inSchool($this->school, fn () => $delivery->fresh()->owedKobo()));
    }

    public function test_price_changes_need_the_bursar(): void
    {
        $this->actingAs($this->storekeeper)->put(route('inventory.variants.update', $this->shirt), [
            'label' => 'Size 10', 'unit_cost' => '4500', 'price' => '7000', 'reorder_level' => 2, 'is_active' => 1, 'reason' => 'Supplier raised prices',
        ])->assertSessionHas('status');
        $this->assertSame(600_000, $this->fresh($this->shirt)->price_kobo);

        $request = $this->inSchool($this->school, fn () => InventoryRequest::where('kind', 'price')->sole());
        $this->actingAs($this->storekeeper)->post(route('inventory.approvals.decide', $request), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->bursar)->post(route('inventory.approvals.decide', $request), ['decision' => 'approve'])->assertSessionHas('status');
        $this->assertSame(700_000, $this->fresh($this->shirt)->price_kobo);
    }

    public function test_issues_to_staff_leave_the_store_only_when_approved(): void
    {
        $department = $this->inSchool($this->school, fn () => Department::first());
        $this->actingAs($this->storekeeper)->post(route('inventory.stock-out'), [
            'type' => 'issue', 'department_id' => $department->id, 'reason' => 'Chalk for the term',
            'lines' => [['variant' => $this->shirt->ulid, 'quantity' => 2]],
        ])->assertSessionHas('status');
        $this->assertSame(5, $this->fresh($this->shirt)->on_hand);

        $request = $this->inSchool($this->school, fn () => InventoryRequest::where('kind', 'issue')->sole());
        $this->actingAs($this->bursar)->post(route('inventory.approvals.decide', $request), ['decision' => 'approve']);
        $this->assertSame(3, $this->fresh($this->shirt)->on_hand);
        $this->inSchool($this->school, fn () => $this->assertSame($department->id, StockMovement::where('type', 'issue')->sole()->department_id));
    }

    public function test_stocktake_records_differences(): void
    {
        $this->actingAs($this->storekeeper)->post(route('inventory.counts.store'))->assertRedirect();
        $count = $this->inSchool($this->school, fn () => StockCount::sole());
        $lines = $this->inSchool($this->school, fn () => $count->lines()->get()->keyBy('item_variant_id'));

        $this->actingAs($this->storekeeper)->put(route('inventory.counts.update', $count), ['counted' => [
            $lines[$this->maths->id]->id => 8, $lines[$this->shirt->id]->id => 5,
        ]])->assertSessionHas('status');
        $this->actingAs($this->storekeeper)->post(route('inventory.counts.close', $count))->assertSessionHas('status');

        $this->assertSame(8, $this->fresh($this->maths)->on_hand);
        $this->inSchool($this->school, function () {
            $movement = StockMovement::where('type', 'count')->sole();
            $this->assertSame(-2, $movement->quantity);
            $this->assertSame($this->storekeeper->id, $movement->user_id);
        });
    }

    public function test_reports_render_and_export(): void
    {
        $owner = $this->schoolUser($this->school, 'proprietor');
        foreach (array_keys(InventoryReports::VIEWS) as $view) {
            $this->actingAs($owner)->get(route('inventory.index', ['view' => $view]))->assertOk();
        }
        $this->actingAs($owner)->get(route('inventory.index', ['view' => 'value']))->assertSee('₦30,000.00')->assertSee('₦40,000.00'); // 10 books at cost / price
        $this->actingAs($owner)->get(route('inventory.export', ['view' => 'stock']))->assertOk()->assertDownload();
        $this->actingAs($owner)->get(route('inventory.export', ['view' => 'stock', 'format' => 'pdf']))->assertOk();
        foreach (['inventory.items', 'inventory.deliveries', 'inventory.book-lists', 'inventory.counts', 'inventory.movements', 'inventory.approvals', 'store.orders', 'store.pickup', 'store.counter'] as $route) {
            $this->actingAs($owner)->get(route($route))->assertOk();
        }
        $this->actingAs($owner)->get(route('inventory.items.show', $this->inSchool($this->school, fn () => $this->maths->item)))->assertOk();
    }
}
