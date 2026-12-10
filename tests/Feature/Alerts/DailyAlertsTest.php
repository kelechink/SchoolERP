<?php

namespace Tests\Feature\Alerts;

use App\Mail\StaffDigest;
use App\Models\Message;
use App\Models\Payment;
use App\Services\Inventory\StockLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Inventory\InventoryFixture;
use Tests\TestCase;

class DailyAlertsTest extends TestCase
{
    use InventoryFixture, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-08 07:15', 'Africa/Lagos')); // a Tuesday
        Cache::flush();
        $this->buildStore();
        Mail::fake();
    }

    public function test_approvers_hear_about_waiting_bank_payments(): void
    {
        $this->artisan('figureedu:daily-alerts')->assertSuccessful();
        Mail::assertNothingQueued(); // nothing waiting, stock fine: silence

        $this->inSchool($this->school, function () {
            Payment::create(['student_id' => $this->ada->id, 'amount_kobo' => 2_500_000, 'method' => 'bank_transfer', 'status' => 'pending_approval', 'reference' => 'TRF-1', 'evidence_path' => 'x.jpg'])
                ->forceFill(['created_at' => now()->subDays(3)])->save();
            Payment::create(['student_id' => $this->ada->id, 'amount_kobo' => 500_000, 'method' => 'bank_transfer', 'status' => 'pending_approval', 'reference' => 'TRF-2', 'evidence_path' => 'y.jpg']);
        });
        $this->bursar->update(['phone' => '08035550000']);
        $proprietor = $this->schoolUser($this->school, 'proprietor');

        $this->artisan('figureedu:daily-alerts')->assertSuccessful();

        Mail::assertQueued(StaffDigest::class, fn ($m) => $m->hasTo($proprietor->email) && $m->heading === '2 bank payment(s) waiting for approval'
            && str_contains($m->lines[0], '₦30,000') && str_contains($m->lines[0], '3 day(s)') && str_contains($m->url, 'status=pending_approval'));
        Mail::assertNotQueued(StaffDigest::class, fn ($m) => $m->hasTo($this->storekeeper->email));
        $this->assertSame(1, $this->inSchool($this->school, fn () => Message::where('kind', 'staff_digest')->count()));
    }

    public function test_storekeepers_hear_about_low_stock_once_until_it_changes(): void
    {
        $this->inSchool($this->school, fn () => app(StockLedger::class)->move($this->shirt, -4, 'count', $this->storekeeper, ['reason' => 'Count correction']));

        $this->artisan('figureedu:daily-alerts')->assertSuccessful();
        Mail::assertQueued(StaffDigest::class, fn ($m) => $m->hasTo($this->storekeeper->email) && str_contains($m->heading, '1 store item(s)')
            && $m->lines === ['School shirt (Size 10): 1 left (reorder at 2)']);
        Mail::assertNotQueued(StaffDigest::class, fn ($m) => $m->hasTo($this->bursar->email) && str_contains($m->heading, 'store'));

        // Same list tomorrow: no repeat.
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-09 07:15', 'Africa/Lagos'));
        $this->artisan('figureedu:daily-alerts');
        Mail::assertNothingQueued();

        // Sold out: the list changed, so they hear again.
        $this->inSchool($this->school, fn () => app(StockLedger::class)->move($this->shirt, -1, 'damage', $this->storekeeper, ['reason' => 'Damaged']));
        $this->artisan('figureedu:daily-alerts');
        Mail::assertQueued(StaffDigest::class, fn ($m) => str_contains($m->heading, '1 out of stock'));

        // Unchanged, but Monday: a weekly reminder.
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-14 07:15', 'Africa/Lagos'));
        $this->artisan('figureedu:daily-alerts');
        Mail::assertQueued(StaffDigest::class);
    }
}
