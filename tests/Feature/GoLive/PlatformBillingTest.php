<?php

namespace Tests\Feature\GoLive;

use App\Models\Message;
use App\Models\PlatformInvoice;
use App\Models\School;
use App\Models\Student;
use App\Services\Platform\PlatformBilling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PlatformBillingTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->school = $this->createSchool(['plan' => 'plus', 'is_founding' => true]);
        $this->inSchool($this->school, function () {
            foreach (range(1, 10) as $i) {
                Student::create(['admission_no' => 'S'.$i, 'first_name' => 'S'.$i, 'last_name' => 'Test', 'gender' => 'male', 'status' => $i === 10 ? 'withdrawn' : 'active']);
            }
        });
    }

    public function test_term_invoices_count_active_students_with_the_founding_discount_once_per_period(): void
    {
        $this->createSchool(['plan' => 'essentials']); // no students: no invoice

        $this->onAdminHost()->actingAs($this->platformAdmin());
        $this->post(route('admin.billing.generate'), ['period' => '2026/2027 First Term', 'due_on' => today()->addDays(14)->toDateString()])
            ->assertSessionHas('status', '1 invoices raised for 2026/2027 First Term.');
        $this->post(route('admin.billing.generate'), ['period' => '2026/2027 First Term', 'due_on' => today()->addDays(14)->toDateString()])
            ->assertSessionHas('status', '0 invoices raised for 2026/2027 First Term.');

        $invoice = PlatformInvoice::sole();
        $this->assertSame(9, $invoice->student_count);
        $this->assertSame(9 * 150_000, $invoice->amount_kobo + $invoice->discount_kobo);
        $this->assertSame(intdiv(9 * 150_000 * 20, 100), $invoice->discount_kobo);
        $this->get(route('admin.billing.index'))->assertOk()->assertSee($invoice->number);
    }

    public function test_long_overdue_schools_become_read_only_until_they_pay_by_paystack(): void
    {
        app(PlatformBilling::class)->generate('First Term', today()->subDays(31));
        $invoice = PlatformInvoice::sole();

        $this->artisan('figureedu:platform-billing')->assertSuccessful();
        $this->assertTrue($this->school->fresh()->isReadOnly());

        // Ordinary changes are refused; billing still works.
        $proprietor = $this->schoolUser($this->school, 'proprietor');
        $this->onSchool($this->school->fresh())->actingAs($proprietor);
        $this->post(route('setup.sessions.store'), ['start_year' => 2030])->assertForbidden();
        $this->get(route('billing.index'))->assertOk()->assertSee($invoice->number)->assertSee('read-only');

        Http::fake(['api.paystack.co/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/x', 'reference' => 'r']])]);
        $this->post(route('billing.pay', $invoice->ulid))->assertRedirect('https://checkout.paystack.com/x');
        $reference = $invoice->fresh()->payment_reference;

        $payload = json_encode(['event' => 'charge.success', 'data' => ['reference' => $reference, 'status' => 'success', 'amount' => $invoice->amount_kobo]]);
        $this->onPlatformSite()->call('POST', route('webhooks.paystack'), [], [], [], [
            'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $payload, config('services.paystack.secret')), 'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertOk();

        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertFalse($this->school->fresh()->isReadOnly());
    }

    public function test_reminders_go_to_the_proprietor_once_a_week(): void
    {
        $this->schoolUser($this->school, 'proprietor', ['phone' => '+2348031234567']);
        app(PlatformBilling::class)->generate('First Term', today()->addDays(2));

        $this->artisan('figureedu:platform-billing');
        $this->artisan('figureedu:platform-billing');
        $this->assertSame(1, $this->inSchool($this->school, fn () => Message::where('kind', 'platform_billing')->count()));
        $this->travel(8)->days();
        $this->artisan('figureedu:platform-billing');
        $this->assertSame(2, $this->inSchool($this->school, fn () => Message::where('kind', 'platform_billing')->count()));
    }
}
