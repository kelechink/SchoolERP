<?php

namespace Tests\Feature\Inventory;

use App\Models\Supplier;
use App\Services\Inventory\StockOperations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierTest extends TestCase
{
    use InventoryFixture, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildStore();
    }

    public function test_suppliers_page_shows_what_each_vendor_supplied_was_paid_and_is_owed(): void
    {
        [$books, $tailor] = $this->inSchool($this->school, function () {
            $ops = app(StockOperations::class);
            $books = Supplier::create(['name' => 'Learn Africa Books', 'phone' => '08030000001']);
            $tailor = Supplier::create(['name' => 'Kano Tailors']);
            // ₦300,000 of books, ₦100,000 paid on delivery, ₦50,000 paid later.
            $d = $ops->receive($books, [['variant' => $this->maths->id, 'quantity' => 100, 'unit_cost_kobo' => 300_000]], $this->storekeeper, ['paid_kobo' => 10_000_000]);
            $ops->paySupplier($d, 5_000_000, $this->bursar);
            // ₦90,000 of shirts, paid in full.
            $ops->receive($tailor, [['variant' => $this->shirt->id, 'quantity' => 20, 'unit_cost_kobo' => 450_000]], $this->storekeeper, ['paid_kobo' => 9_000_000]);

            return [$books, $tailor];
        });

        $this->actingAs($this->bursar)->get(route('inventory.suppliers'))->assertOk()
            ->assertSeeInOrder(['Kano Tailors', '₦90,000', '₦90,000', '₦0', 'Learn Africa Books', '₦300,000', '₦150,000', '₦150,000'])
            ->assertSee('to 1 supplier(s)');

        $this->actingAs($this->bursar)->get(route('inventory.suppliers.show', $books))->assertOk()
            ->assertSee('New General Mathematics JSS 1')->assertSee('₦150,000')->assertSee('₦50,000')->assertSee($this->bursar->name);

        // Storekeepers keep contact details; others cannot.
        $this->actingAs($this->storekeeper)->put(route('inventory.suppliers.update', $tailor), ['name' => 'Kano Tailors Ltd', 'phone' => '08039999999'])->assertRedirect();
        $this->assertSame('Kano Tailors Ltd', $tailor->fresh()->name);
        $this->actingAs($this->bursar)->put(route('inventory.suppliers.update', $tailor), ['name' => 'X'])->assertForbidden();
    }
}
