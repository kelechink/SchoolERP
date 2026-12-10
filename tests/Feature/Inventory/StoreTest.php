<?php

namespace Tests\Feature\Inventory;

use App\Models\ClassArm;
use App\Models\InventoryRequest;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Message;
use App\Models\StoreCashReconciliation;
use App\Models\StoreOrder;
use App\Models\Term;
use App\Services\Inventory\SchoolStore;
use App\Services\Inventory\StockException;
use App\Services\Inventory\StockOperations;
use App\Services\People\StudentRegistrar;
use App\Services\Portal\LoginCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StoreTest extends TestCase
{
    use InventoryFixture, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildStore();
    }

    private function checkout(string $method, ?array $lines = null)
    {
        return $this->actingAs($this->parentUser())->post(route('portal.store.checkout'), [
            'child' => $this->ada->ulid, 'method' => $method,
            'lines' => $lines ?? [$this->maths->ulid => 1, $this->shirt->ulid => 2],
        ]);
    }

    private function order(): StoreOrder
    {
        return $this->inSchool($this->school, fn () => StoreOrder::latest('id')->firstOrFail()->load('items'));
    }

    public function test_parent_sees_their_childs_class_items_and_orders_to_pay_at_pickup(): void
    {
        $this->actingAs($this->parentUser())->get(route('portal.store'))->assertOk()
            ->assertSee('New General Mathematics JSS 1')->assertSee('School shirt');

        $this->checkout('cash')->assertRedirect();
        $order = $this->order();
        $this->assertSame('reserved', $order->status);
        $this->assertSame(1_600_000, $order->total_kobo);
        $this->assertSame(9, $this->fresh($this->maths)->available(), 'reserved, not yet out of stock');
        $this->assertSame(10, $this->fresh($this->maths)->on_hand);

        // The storekeeper takes cash, then hands over only the book (shirts are in the wash).
        $this->actingAs($this->storekeeper)->post(route('store.orders.payment', $order), ['method' => 'cash'])->assertSessionHas('status');
        $book = $order->items->firstWhere('item_variant_id', $this->maths->id);
        $shirts = $order->items->firstWhere('item_variant_id', $this->shirt->id);
        $this->actingAs($this->storekeeper)->post(route('store.orders.collect', $order), ['quantities' => [$book->id => 1, $shirts->id => 0]])->assertSessionHas('status');
        $this->assertSame('partly_collected', $this->order()->status);
        $this->assertSame(9, $this->fresh($this->maths)->on_hand, 'stock falls on collection');

        $this->actingAs($this->storekeeper)->post(route('store.orders.collect', $order), ['quantities' => [$shirts->id => 2]]);
        $this->assertSame('collected', $this->order()->status);
        $this->assertSame(3, $this->fresh($this->shirt)->on_hand);
        $this->assertSame(0, $this->fresh($this->shirt)->reserved);

        $this->inSchool($this->school, function () {
            $this->assertSame(1, Message::where('kind', 'store_receipt')->count());
            $this->assertSame(2, Message::where('kind', 'store_collected')->count());
        });
    }

    public function test_a_pickup_code_works_once(): void
    {
        $order = $this->inSchool($this->school, function () {
            $store = app(SchoolStore::class);
            $order = $store->place([$this->maths->id => 1], 'cash', $this->ada, $this->obi, null);

            return $store->markPaid($order, 'cash', $this->storekeeper)->load('items');
        });

        $sync = fn (string $clientId) => $this->actingAs($this->storekeeper)->postJson(route('store.pickup.sync'), ['changes' => [
            ['client_id' => $clientId, 'code' => strtolower($order->pickup_code), 'quantities' => [$order->items[0]->id => 1]],
        ]]);
        $sync('scan-1')->assertOk()->assertJsonPath('results.0.outcome', 'applied');
        $sync('scan-1')->assertJsonPath('results.0.duplicate', true); // the same offline scan sent twice counts once
        $sync('scan-2')->assertJsonPath('results.0.outcome', 'rejected')
            ->assertJsonPath('results.0.message', fn ($m) => str_contains($m, 'already been used'));

        $this->assertSame(9, $this->fresh($this->maths)->on_hand);
        $this->inSchool($this->school, fn () => $this->assertSame(1, $order->pickups()->count()));
    }

    public function test_an_unpaid_order_cannot_be_collected_and_offline_payment_is_taken_first(): void
    {
        $this->checkout('cash', [$this->shirt->ulid => 1]);
        $order = $this->order();
        $this->actingAs($this->storekeeper)->post(route('store.orders.collect', $order), ['quantities' => [$order->items[0]->id => 1]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'not paid yet'));

        $this->actingAs($this->storekeeper)->postJson(route('store.pickup.sync'), ['changes' => [
            ['client_id' => 'c1', 'code' => $order->pickup_code, 'quantities' => [$order->items[0]->id => 1], 'payment' => 'pos'],
        ]])->assertJsonPath('results.0.outcome', 'applied');
        $this->assertSame('collected', $this->order()->status);
        $this->assertSame('pos', $this->order()->payment_method);
    }

    public function test_nobody_can_order_more_than_is_available(): void
    {
        $this->checkout('cash', [$this->shirt->ulid => 4]);
        $this->checkout('cash', [$this->shirt->ulid => 2])->assertSessionHas('error', 'Only 1 of School shirt (Size 10) left.');
        $this->inSchool($this->school, fn () => $this->assertSame(1, StoreOrder::count()));
    }

    public function test_online_payment_is_confirmed_once_by_the_webhook(): void
    {
        Http::fake(['*/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/st', 'reference' => 'x']])]);
        $this->checkout('paystack')->assertRedirect('https://checkout.paystack.com/st');
        $order = $this->order();
        $this->assertSame('pending', $order->status);

        $payload = fn ($id) => json_encode(['event' => 'charge.success', 'data' => ['id' => $id, 'status' => 'success', 'reference' => $order->reference,
            'amount' => $order->total_kobo, 'paid_at' => now()->toIso8601String(), 'channel' => 'card', 'customer' => ['email' => 'p@example.test']]]);
        $post = function ($body) {
            $this->onPlatformSite();

            return $this->call('POST', '/webhooks/paystack', [], [], [], ['CONTENT_TYPE' => 'application/json',
                'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $body, config('services.paystack.secret'))], $body);
        };
        $post($payload(1))->assertOk()->assertJson(['status' => 'ok']);
        $post($payload(1))->assertJson(['status' => 'duplicate']);

        $this->assertSame('paid', $this->order()->status);
        $this->inSchool($this->school, fn () => $this->assertSame(1, Message::where('kind', 'store_receipt')->count()));
        $this->onSchool($this->school);
        $this->actingAs($this->parentUser())->get(route('portal.store.order', $order))->assertSee($order->pickup_code)->assertSee('Pickup QR code');
    }

    public function test_unpaid_holds_expire_and_release_stock(): void
    {
        $this->checkout('cash', [$this->shirt->ulid => 3]);
        $this->assertSame(2, $this->fresh($this->shirt)->available());
        $this->travel(SchoolStore::PICKUP_HOLD_DAYS + 1)->days();
        $this->artisan('figureedu:store-holds')->assertSuccessful();
        $this->assertSame('cancelled', $this->order()->status);
        $this->assertSame(5, $this->fresh($this->shirt)->available());
    }

    public function test_adding_an_order_to_the_fees_invoice_needs_the_bursar(): void
    {
        $this->inSchool($this->school, fn () => Invoice::create(['student_id' => $this->ada->id, 'term_id' => Term::current()->id, 'number' => 'INV-1', 'status' => 'paid']));
        $this->checkout('invoice', [$this->maths->ulid => 1]);
        $order = $this->order();
        $this->assertSame('reserved', $order->status);

        $request = $this->inSchool($this->school, fn () => InventoryRequest::where('kind', 'invoice')->sole());
        $this->actingAs($this->bursar)->post(route('inventory.approvals.decide', $request), ['decision' => 'approve'])->assertSessionHas('status');

        $this->assertSame('paid', $this->order()->status);
        $this->inSchool($this->school, function () {
            $line = InvoiceLine::where('description', 'like', 'School store order%')->sole();
            $this->assertSame(400_000, $line->amount_kobo);
            $this->assertSame('open', $line->invoice->fresh()->status, 'a paid invoice reopens for the new line');
        });
    }

    public function test_refunds_need_approval_and_release_uncollected_stock(): void
    {
        $order = $this->inSchool($this->school, function () {
            $store = app(SchoolStore::class);

            return $store->markPaid($store->place([$this->shirt->id => 2], 'cash', $this->ada, $this->obi, null), 'cash', $this->storekeeper);
        });
        $this->actingAs($this->storekeeper)->post(route('store.orders.refund', $order), ['reason' => 'Wrong size'])->assertSessionHas('status');
        $this->assertSame('paid', $this->order()->status);

        $request = $this->inSchool($this->school, fn () => InventoryRequest::where('kind', 'refund')->sole());
        $this->actingAs($this->bursar)->post(route('inventory.approvals.decide', $request), ['decision' => 'approve']);
        $this->assertSame('refunded', $this->order()->status);
        $this->assertSame(5, $this->fresh($this->shirt)->available());
    }

    public function test_counter_sale_and_daily_cash_reconciliation(): void
    {
        $this->actingAs($this->storekeeper)->post(route('store.counter.store'), [
            'method' => 'cash', 'student' => $this->ada->admission_no, 'lines' => [$this->shirt->ulid => 1, $this->maths->ulid => 0],
        ])->assertRedirect();
        $this->assertSame('collected', $this->order()->status);
        $this->assertSame(4, $this->fresh($this->shirt)->on_hand);

        $this->actingAs($this->bursar)->get(route('inventory.approvals'))->assertSee('₦6,000.00');
        $this->actingAs($this->bursar)->post(route('inventory.cash.reconcile'), [
            'for_date' => now()->timezone(config('figureedu.timezone'))->toDateString(), 'storekeeper_id' => $this->storekeeper->id, 'counted' => '5500',
        ])->assertSessionHas('error', fn ($m) => str_contains($m, '₦500.00 short'));
        $this->inSchool($this->school, fn () => $this->assertSame(600_000, StoreCashReconciliation::sole()->expected_kobo));
    }

    public function test_parents_see_only_their_own_orders(): void
    {
        $this->checkout('cash', [$this->shirt->ulid => 1]);
        $order = $this->order();
        $other = $this->inSchool($this->school, fn () => app(LoginCodes::class)->userFor(
            app(StudentRegistrar::class)->register(['first_name' => 'Kemi', 'last_name' => 'Ade', 'gender' => 'female'],
                ClassArm::first(), [['name' => 'Mr Ade', 'phone' => '08032222222']])->guardians()->first()->phone));

        $this->actingAs($other)->get(route('portal.store.order', $order))->assertNotFound();
        $this->actingAs($other)->post(route('portal.store.cancel', $order))->assertNotFound();
    }

    public function test_storekeeper_sees_only_the_store_and_inventory(): void
    {
        $this->actingAs($this->storekeeper)->get(route('store.pickup'))->assertOk();
        $this->actingAs($this->storekeeper)->get(route('inventory.index'))->assertOk();
        $this->actingAs($this->storekeeper)->get(route('students.index'))->assertForbidden();
        $this->actingAs($this->storekeeper)->get(route('fees.invoices'))->assertForbidden();
        $this->actingAs($this->storekeeper)->get(route('dashboard'))->assertOk()->assertSee('Store and inventory');
    }

    public function test_the_store_is_off_without_the_inventory_module(): void
    {
        $plus = $this->schoolWithStructure(['jss'], ['plan' => 'plus']);
        $owner = $this->schoolUser($plus, 'proprietor');
        $this->onSchool($plus)->actingAs($owner)->get('/inventory')->assertNotFound();
    }

    public function test_held_stock_cannot_be_written_off(): void
    {
        $this->checkout('cash', [$this->shirt->ulid => 5]);
        $this->expectException(StockException::class);
        $this->inSchool($this->school, fn () => app(StockOperations::class)->loss($this->shirt->fresh(), 1, 'damage', $this->storekeeper, 'Torn'));
    }
}
