<?php

namespace Tests\Feature\Fees;

use App\Models\Discount;
use App\Models\FeeStructure;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Fees\Balance;
use App\Services\Fees\PaymentRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    use FeesFixture, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildFees();
    }

    private function generate($term = null): Invoice
    {
        $this->onSchool($this->school)->actingAs($this->schoolUser($this->school, 'bursar'))
            ->post(route('fees.invoices.generate'), ['term' => ($term ?? $this->term)->ulid])->assertRedirect();

        return $this->inSchool($this->school, fn () => Invoice::with('lines')->where('term_id', ($term ?? $this->term)->id)->sole());
    }

    private function pay(int $kobo): Payment
    {
        return $this->inSchool($this->school, fn () => app(PaymentRecorder::class)
            ->confirmOnline('REF-'.uniqid(), $kobo, [], $this->student, 'dedicated_account'));
    }

    public function test_invoice_has_compulsory_items_discounts_and_chosen_optional_items(): void
    {
        $this->inSchool($this->school, function () {
            $d = Discount::create(['name' => 'Staff child', 'type' => 'percent', 'value' => 50, 'fee_item_id' => $this->tuition->id]);
            $this->student->discounts()->attach($d);
            $this->student->optionalFees()->attach($this->bus);
        });

        $invoice = $this->generate();
        $this->assertMatchesRegularExpression('#^INV/\d{4}/00001$#', $invoice->number);
        $this->assertSame(['Tuition', 'Books', 'School bus'], $invoice->lines->pluck('description')->all());
        $this->assertSame(13_500_000, $invoice->totalKobo());
        $this->assertSame(5_000_000, $invoice->discountKobo());
        $this->assertSame(8_500_000, $invoice->balanceKobo());

        // Running again creates nothing new.
        $this->post(route('fees.invoices.generate'), ['term' => $this->term->ulid])->assertSessionHas('status', 'Every student already has an invoice for this term.');
    }

    public function test_optional_items_are_left_out_unless_chosen(): void
    {
        $this->assertSame(12_000_000, $this->generate()->balanceKobo());
    }

    public function test_allocation_pays_the_oldest_lines_first(): void
    {
        $invoice = $this->generate();
        $this->pay(11_000_000); // tuition in full, ₦10,000 of books

        $this->inSchool($this->school, function () use ($invoice) {
            $lines = $invoice->fresh('lines')->lines->keyBy('description');
            $this->assertSame(10_000_000, $lines['Tuition']->paid_kobo);
            $this->assertSame(1_000_000, $lines['Books']->paid_kobo);
            $this->assertSame('open', $invoice->fresh()->status);
        });
    }

    public function test_unpaid_balance_is_carried_forward_and_paid_before_new_fees(): void
    {
        $first = $this->generate();
        $this->pay(11_000_000); // ₦10,000 of books still owed

        $second = $this->generate($this->nextTerm);
        $this->assertSame('Balance brought forward ('.$first->number.')', $second->lines->first()->description);
        $this->assertSame(1_000_000, $second->lines->first()->amount_kobo);
        $this->assertSame('carried', $this->inSchool($this->school, fn () => $first->fresh()->status));
        $this->assertSame(13_000_000, $this->inSchool($this->school, fn () => Balance::forStudent($this->student)));

        $this->pay(1_500_000);
        $this->inSchool($this->school, function () use ($second) {
            $lines = $second->fresh('lines')->lines;
            $this->assertSame(1_000_000, $lines[0]->paid_kobo); // brought-forward line first
            $this->assertSame(500_000, $lines[1]->paid_kobo);   // then tuition
        });
    }

    public function test_overpayment_becomes_credit_used_by_the_next_invoice(): void
    {
        $this->generate();
        $payment = $this->pay(13_000_000); // ₦10,000 over

        $this->inSchool($this->school, function () use ($payment) {
            $this->assertSame(1_000_000, $payment->fresh()->unallocated_kobo);
            $this->assertSame(-1_000_000, Balance::forStudent($this->student));
        });

        $next = $this->generate($this->nextTerm);
        $this->assertSame(11_000_000, $next->balanceKobo());
        $this->assertSame(0, $this->inSchool($this->school, fn () => $payment->fresh()->unallocated_kobo));
    }

    public function test_instalments_must_add_up_to_the_balance(): void
    {
        $invoice = $this->generate();

        $this->put(route('fees.invoices.instalments', $invoice), ['instalments' => [
            ['due_on' => '2026-10-01', 'amount' => '60,000'], ['due_on' => '2026-11-01', 'amount' => '50,000'],
        ]])->assertSessionHasErrors('instalments');

        $this->put(route('fees.invoices.instalments', $invoice), ['instalments' => [
            ['due_on' => '2026-10-01', 'amount' => '60,000'], ['due_on' => '2026-11-01', 'amount' => '60,000'],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(2, $this->inSchool($this->school, fn () => $invoice->instalments()->count()));
    }

    public function test_an_unpaid_invoice_can_be_voided_and_raised_again(): void
    {
        $invoice = $this->generate();
        $this->get(route('fees.invoices.show', $invoice))->assertOk()->assertSee('Pay link');
        $this->delete(route('fees.invoices.void', $invoice), ['reason' => 'Wrong class'])->assertRedirect();
        $this->assertSame(0, $this->inSchool($this->school, fn () => Invoice::count()));
        $this->generate();
    }

    public function test_pages_render(): void
    {
        $invoice = $this->generate();
        $this->pay(5_000_000);

        foreach ([route('fees.invoices'), route('fees.payments'), route('fees.debtors'), route('fees.structure'), route('fees.items'),
            route('fees.students.show', $this->student), route('fees.invoices.show', $invoice)] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get(route('fees.debtors'))->assertSee('Payer Funmi')->assertSee('₦70,000.00');
        $this->get(route('fees.debtors.export'))->assertDownload();
        $this->assertSame('application/pdf', $this->get(route('fees.invoices.pdf', $invoice))->headers->get('content-type'));
    }

    public function test_fee_structure_is_saved_in_naira(): void
    {
        $this->onSchool($this->school)->actingAs($this->schoolUser($this->school, 'bursar'))
            ->put(route('fees.structure.update'), ['term' => $this->term->ulid, 'amounts' => [$this->arm->school_class_id => [$this->tuition->id => '125,000.50', $this->books->id => '']]])
            ->assertRedirect();

        $this->inSchool($this->school, function () {
            $this->assertSame(12_500_050, FeeStructure::where(['term_id' => $this->term->id, 'fee_item_id' => $this->tuition->id])->value('amount_kobo'));
            $this->assertFalse(FeeStructure::where(['term_id' => $this->term->id, 'fee_item_id' => $this->books->id])->exists());
        });
    }

    public function test_teachers_cannot_see_fees(): void
    {
        $this->onSchool($this->school)->actingAs($this->schoolUser($this->school, 'subject_teacher'))
            ->get(route('fees.invoices'))->assertForbidden();
    }
}
