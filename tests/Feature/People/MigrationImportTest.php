<?php

namespace Tests\Feature\People;

use App\Models\Invoice;
use App\Models\ResultPublication;
use App\Models\ResultSummary;
use App\Models\Score;
use App\Models\Student;
use App\Models\SubjectResult;
use App\Models\Term;
use App\Services\Fees\InvoiceGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Feature\Fees\FeesFixture;
use Tests\TestCase;

class MigrationImportTest extends TestCase
{
    use FeesFixture, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildFees();
    }

    private function csv(array $rows): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('import.csv', implode("\n", array_map(fn ($r) => implode(',', $r), $rows))."\n");
    }

    public function test_opening_balances_go_on_the_current_invoice_or_wait_for_the_next(): void
    {
        $owner = $this->schoolUser($this->school, 'proprietor');
        $this->inSchool($this->school, function () {
            app(InvoiceGenerator::class)->generate($this->term); // Funmi has this term's invoice
            $tola = Student::create(['admission_no' => 'F2', 'first_name' => 'Tola', 'last_name' => 'New', 'gender' => 'male', 'status' => 'active']);
            $tola->enrollIn($this->arm, $this->term->academicSession);
        });

        $this->onSchool($this->school)->actingAs($owner)->get(route('fees.debtors'))->assertSee('Import opening balances');
        $this->post(route('imports.store', 'balances'), ['file' => $this->csv([['admission_no', 'amount_owed', 'note'], ['F1', '45000', 'Old arrears'], ['F2', '-5', ''], ['NOPE', '10', '']])])
            ->assertOk()->assertSee('No student has admission number NOPE')->assertSee('amount owed');
        $this->assertSame(0, $this->inSchool($this->school, fn () => Student::sum('opening_balance_kobo')));

        $this->post(route('imports.store', 'balances'), ['file' => $this->csv([['admission_no', 'amount_owed', 'note'], ['F1', '45000', 'Old arrears'], ['F2', '12500.50', '']])])
            ->assertRedirect(route('fees.debtors'));

        $this->inSchool($this->school, function () {
            $invoice = Invoice::with('lines')->where('student_id', $this->student->id)->sole();
            $this->assertSame(12_000_000 + 4_500_000, $invoice->balanceKobo());
            $this->assertTrue($invoice->lines->contains(fn ($l) => $l->description === 'Opening balance (Old arrears)'));
            $tola = Student::where('admission_no', 'F2')->sole();
            $this->assertSame(1_250_050, $tola->opening_balance_kobo); // waits for an invoice
            app(InvoiceGenerator::class)->generate($this->term);
            $this->assertSame(0, $tola->fresh()->opening_balance_kobo);
            $this->assertSame(12_000_000 + 1_250_050, Invoice::with('lines')->where('student_id', $tola->id)->sole()->balanceKobo());
        });

        // A teacher may not import money.
        $this->actingAs($this->schoolUser($this->school, 'admin_officer'))->get(route('imports.create', 'balances'))->assertForbidden();
    }

    public function test_past_results_are_shared_into_the_ca_columns_graded_ranked_and_published(): void
    {
        $owner = $this->schoolUser($this->school, 'proprietor');
        $this->inSchool($this->school, function () {
            $this->nextTerm->makeCurrent(); // the school starts on FigureEdu in second term
            $bola = Student::create(['admission_no' => 'F2', 'first_name' => 'Bola', 'last_name' => 'Two', 'gender' => 'male', 'status' => 'active']);
            $bola->enrollIn($this->arm, $this->term->academicSession);
        });
        $subject = $this->inSchool($this->school, fn () => $this->arm->schoolClass->subjects()->first());

        $this->onSchool($this->school)->actingAs($owner);
        $this->post(route('imports.store', 'results'), ['file' => $this->csv([['admission_no', 'term', 'subject', 'ca', 'exam'],
            ['F1', '2', $subject->name, '30', '50'],   // the current term: refused
            ['F1', '1', 'Basket weaving', '30', '50'],
            ['F1', '1', $subject->name, '45', '50'],    // CA is worth 40
        ])])->assertOk()->assertSee('earlier term of this session')->assertSee('No subject called Basket weaving')->assertSee('more than the 40 marks');

        $this->post(route('imports.store', 'results'), ['file' => $this->csv([['admission_no', 'term', 'subject', 'ca', 'exam'],
            ['F1', '1', strtoupper($subject->name), '33', '52'],
            ['F2', '1', $subject->name, '20', '40'],
        ])])->assertRedirect(route('results.home'));

        $this->inSchool($this->school, function () use ($subject) {
            $funmi = Score::where(['student_id' => $this->student->id, 'term_id' => $this->term->id])->orderBy('assessment_component_id')->pluck('value')->map(fn ($v) => (float) $v)->all();
            $this->assertSame([16.5, 16.5, 52.0], $funmi);
            $result = SubjectResult::where(['student_id' => $this->student->id, 'term_id' => $this->term->id, 'subject_id' => $subject->id])->sole();
            $this->assertEquals(85, $result->total);
            $this->assertSame(1, $result->position);
            $this->assertSame(2, ResultSummary::where(['student_id' => Student::where('admission_no', 'F2')->value('id'), 'term_id' => $this->term->id])->sole()->position);
            $this->assertSame('published', ResultPublication::where(['term_id' => $this->term->id, 'class_arm_id' => $this->arm->id])->value('status'));
        });

        $this->actingAs($this->schoolUser($this->school, 'admin_officer'))->get(route('imports.create', 'results'))->assertForbidden();
    }
}
