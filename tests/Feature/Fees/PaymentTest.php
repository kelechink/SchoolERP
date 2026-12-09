<?php

namespace Tests\Feature\Fees;

use App\Http\Controllers\Fees\PayController;
use App\Models\DedicatedAccount;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\WebhookEvent;
use App\Services\Fees\FeeClearance;
use App\Services\Fees\InvoiceGenerator;
use App\Services\Fees\PaymentRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use FeesFixture, RefreshDatabase;

    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildFees();
        $this->invoice = $this->inSchool($this->school, fn () => app(InvoiceGenerator::class)->generate($this->term) && true
            ? Invoice::sole() : null);
    }

    private function initiated(string $reference = 'FE-TEST1', int $kobo = 5_000_000): Payment
    {
        return $this->inSchool($this->school, fn () => Payment::create([
            'student_id' => $this->student->id, 'invoice_id' => $this->invoice->id, 'amount_kobo' => $kobo,
            'method' => 'paystack', 'status' => 'initiated', 'reference' => $reference,
        ]));
    }

    public function test_the_same_webhook_twice_creates_one_payment(): void
    {
        $this->initiated();
        $payload = $this->paystackPayload('FE-TEST1', 5_000_000);

        $this->postWebhook($payload)->assertOk()->assertJson(['status' => 'ok']);
        $this->postWebhook($payload)->assertOk()->assertJson(['status' => 'duplicate']);

        $this->inSchool($this->school, function () {
            $payment = Payment::sole();
            $this->assertSame('successful', $payment->status);
            $this->assertNotNull($payment->receipt_no);
            $this->assertSame(1, PaymentAllocation::count());
            $this->assertSame(5_000_000, $this->invoice->fresh('lines')->paidKobo());
        });
        $this->assertSame(1, WebhookEvent::count());
    }

    public function test_a_repeated_confirmation_with_a_new_event_id_is_still_applied_once(): void
    {
        // Paystack retries can arrive as different events for the same reference (e.g. after a callback verify).
        $this->initiated();
        $this->postWebhook($this->paystackPayload('FE-TEST1', 5_000_000))->assertOk();
        $this->inSchool($this->school, fn () => app(PaymentRecorder::class)->confirmOnline('FE-TEST1', 5_000_000, []));

        $this->inSchool($this->school, fn () => $this->assertSame(5_000_000, $this->invoice->fresh('lines')->paidKobo()));
    }

    public function test_webhook_with_a_bad_signature_is_refused(): void
    {
        $this->initiated();
        $this->postWebhook($this->paystackPayload('FE-TEST1', 5_000_000), 'not-a-signature')->assertStatus(401);
        $this->inSchool($this->school, fn () => $this->assertSame('initiated', Payment::sole()->status));
    }

    public function test_unknown_references_are_logged_but_not_applied(): void
    {
        $this->postWebhook($this->paystackPayload('SOMEONE-ELSE', 100))->assertOk()->assertJson(['status' => 'unmatched']);
        $this->assertSame(0, Payment::withoutGlobalScopes()->count());
    }

    public function test_transfer_to_a_dedicated_account_is_recorded(): void
    {
        $this->inSchool($this->school, fn () => DedicatedAccount::create(['student_id' => $this->student->id, 'customer_code' => 'CUS_abc', 'status' => 'active']));
        $payload = $this->paystackPayload('TRF-1', 2_000_000, ['channel' => 'dedicated_nuban', 'customer' => ['customer_code' => 'CUS_abc']]);

        $this->postWebhook($payload)->assertOk();
        $this->postWebhook($payload)->assertOk();

        $this->inSchool($this->school, function () {
            $p = Payment::sole();
            $this->assertSame('dedicated_account', $p->method);
            $this->assertSame(2_000_000, $p->amount_kobo);
        });
    }

    public function test_dedicated_account_is_provisioned_through_paystack(): void
    {
        Http::fake([
            '*/customer' => Http::response(['status' => true, 'data' => ['customer_code' => 'CUS_new']]),
            '*/dedicated_account' => Http::response(['status' => true, 'data' => ['account_number' => '9930000001', 'account_name' => 'FIGUREEDU/PAYER FUNMI', 'bank' => ['name' => 'Wema Bank']]]),
        ]);

        $this->onSchool($this->school)->actingAs($this->schoolUser($this->school, 'bursar'))
            ->post(route('fees.students.dedicated', $this->student))->assertSessionHas('status');

        $this->inSchool($this->school, fn () => $this->assertSame('9930000001', DedicatedAccount::sole()->account_number));
    }

    public function test_pay_link_starts_a_paystack_payment(): void
    {
        Http::fake(['*/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/abc', 'reference' => 'x']])]);
        $this->onSchool($this->school);
        $link = $this->inSchool($this->school, fn () => PayController::link($this->invoice));

        $this->get(route('pay.show', $this->invoice))->assertForbidden(); // unsigned
        $this->get($link)->assertOk()->assertSee('₦120,000.00');

        $this->post($link, ['amount' => '200,000'])->assertSessionHasErrors('amount');
        $this->post($link, ['amount' => '50,000'])->assertRedirect('https://checkout.paystack.com/abc');

        $payment = $this->inSchool($this->school, fn () => Payment::sole());
        $this->assertSame('initiated', $payment->status);
        Http::assertSent(fn ($r) => $r['amount'] === 5_000_000 && $r['reference'] === $payment->reference);
    }

    public function test_callback_verifies_with_paystack(): void
    {
        $payment = $this->initiated('FE-CB');
        Http::fake(['*/transaction/verify/FE-CB' => Http::response(['status' => true, 'data' => ['status' => 'success', 'amount' => 5_000_000, 'reference' => 'FE-CB']])]);

        $this->onSchool($this->school)->get(route('pay.callback', ['reference' => 'FE-CB']))->assertOk()->assertSee('Payment received');
        $this->inSchool($this->school, fn () => $this->assertTrue($payment->fresh()->isSuccessful()));
    }

    public function test_bursar_records_small_cash_payments_directly(): void
    {
        Storage::fake('local');
        $bursar = $this->schoolUser($this->school, 'bursar');
        $this->onSchool($this->school)->actingAs($bursar)->post(route('fees.payments.store', $this->student), [
            'amount' => '20,000', 'method' => 'cash', 'paid_at' => today()->toDateString(), 'evidence' => UploadedFile::fake()->image('teller.jpg'),
        ])->assertSessionHas('status');

        $this->inSchool($this->school, function () {
            $p = Payment::sole();
            $this->assertSame('successful', $p->status);
            Storage::disk('local')->assertExists($p->evidence_path);
            $this->assertStringStartsWith('schools/'.$this->school->id.'/payments/', $p->evidence_path);
        });
        $this->get(route('fees.payments.receipt', $this->inSchool($this->school, fn () => Payment::sole())))->assertOk();
    }

    public function test_large_or_admin_recorded_payments_need_a_second_person(): void
    {
        $bursar = $this->schoolUser($this->school, 'bursar');
        $this->onSchool($this->school)->actingAs($bursar)->post(route('fees.payments.store', $this->student), [
            'amount' => '100,000', 'method' => 'transfer', 'paid_at' => today()->toDateString(),
        ]);
        $payment = $this->inSchool($this->school, fn () => Payment::sole());
        $this->assertSame('pending_approval', $payment->status);
        $this->assertSame(0, $this->inSchool($this->school, fn () => PaymentAllocation::count()));

        // Not by the person who recorded it.
        $this->post(route('fees.payments.approve', $payment))->assertForbidden();

        $this->actingAs($this->schoolUser($this->school, 'proprietor'))->post(route('fees.payments.approve', $payment))->assertRedirect();
        $this->inSchool($this->school, function () use ($payment) {
            $this->assertSame('successful', $payment->fresh()->status);
            $this->assertSame(10_000_000, $this->invoice->fresh('lines')->paidKobo());
        });

        // An admin officer's payment always waits; it can be rejected.
        $this->actingAs($this->schoolUser($this->school, 'admin_officer'))->post(route('fees.payments.store', $this->student), [
            'amount' => '1,000', 'method' => 'pos', 'paid_at' => today()->toDateString(),
        ]);
        $second = $this->inSchool($this->school, fn () => Payment::latest('id')->first());
        $this->assertSame('pending_approval', $second->status);
        $this->actingAs($bursar)->post(route('fees.payments.reject', $second), ['reason' => 'No such teller'])->assertRedirect();
        $this->assertSame('rejected', $this->inSchool($this->school, fn () => $second->fresh()->status));
    }

    public function test_fee_clearance_rule_controls_what_owing_parents_see(): void
    {
        $this->inSchool($this->school, function () {
            $clearance = app(FeeClearance::class);
            $this->assertSame('full', $clearance->resultAccess($this->student)); // default

            $this->school->putSettings(['fee_clearance_rule' => 'none']);
            $this->assertSame('none', $clearance->resultAccess($this->student));

            app(PaymentRecorder::class)->confirmOnline('ALL', 12_000_000, [], $this->student, 'dedicated_account');
            $this->assertSame('full', $clearance->resultAccess($this->student)); // paid up
        });
    }
}
