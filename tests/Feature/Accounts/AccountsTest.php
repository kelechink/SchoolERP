<?php

namespace Tests\Feature\Accounts;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Payment;
use App\Models\PayrollRun;
use App\Models\School;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountsTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00', 'Africa/Lagos'));
        Storage::fake('local');
        $this->school = $this->schoolWithStructure(['jss']);
    }

    private function category(): ExpenseCategory
    {
        return $this->inSchool($this->school, function () {
            ExpenseCategory::ensureDefaults();

            return ExpenseCategory::where('name', 'Diesel and power')->sole();
        });
    }

    public function test_an_expense_is_recorded_with_a_receipt_and_approved_by_someone_else(): void
    {
        $accountant = $this->schoolUser($this->school, 'accountant');
        $bursar = $this->schoolUser($this->school, 'bursar');
        $diesel = $this->category();

        $this->onSchool($this->school)->actingAs($accountant)->get(route('accounts.expenses'))->assertOk()->assertSee('Record an expense')->assertSee('Diesel and power');
        $this->post(route('accounts.expenses.store'), ['expense_category_id' => $diesel->id, 'amount' => '45000.50', 'spent_on' => '2026-12-09',
            'payee' => 'Total filling station', 'method' => 'cash', 'receipt' => UploadedFile::fake()->image('receipt.jpg')])->assertRedirect()->assertSessionHasNoErrors();
        $expense = $this->inSchool($this->school, fn () => Expense::sole());
        $this->assertSame(4_500_050, $expense->amount_kobo);
        $this->assertSame('pending', $expense->status);
        Storage::disk('local')->assertExists($expense->receipt_path);

        // Future dates and other schools' categories are refused.
        $this->post(route('accounts.expenses.store'), ['expense_category_id' => $diesel->id, 'amount' => 10, 'spent_on' => '2026-12-20', 'payee' => 'X', 'method' => 'cash'])->assertSessionHasErrors('spent_on');

        // The recorder cannot approve, and an accountant has no approval right at all.
        $this->post(route('accounts.expenses.approve', $expense))->assertForbidden();
        $this->actingAs($bursar)->get(route('accounts.expenses'))->assertSee('Approve');
        $this->post(route('accounts.expenses.approve', $expense))->assertRedirect();
        $this->assertSame('approved', $expense->fresh()->status);
        $this->post(route('accounts.expenses.reject', $expense), ['reason' => 'x'])->assertStatus(422);
        $this->get(route('accounts.expenses.receipt', $expense))->assertOk();

        $this->actingAs($this->schoolUser($this->school, 'class_teacher'))->get(route('accounts.expenses'))->assertForbidden();
        $this->assertDatabaseHas('activity_log', ['subject_type' => Expense::class, 'event' => 'updated']);
    }

    public function test_a_bursar_cannot_approve_their_own_expense_and_rejections_keep_the_reason(): void
    {
        $bursar = $this->schoolUser($this->school, 'bursar');
        $owner = $this->schoolUser($this->school, 'proprietor');
        $diesel = $this->category();
        $this->onSchool($this->school)->actingAs($bursar)->post(route('accounts.expenses.store'), ['expense_category_id' => $diesel->id, 'amount' => 5000, 'spent_on' => '2026-12-10', 'payee' => 'Mechanic', 'method' => 'transfer']);
        $expense = $this->inSchool($this->school, fn () => Expense::sole());
        $this->get(route('accounts.expenses'))->assertDontSee('>Approve<', false);
        $this->post(route('accounts.expenses.approve', $expense))->assertForbidden();
        $this->actingAs($owner)->post(route('accounts.expenses.reject', $expense), ['reason' => 'No receipt'])->assertRedirect();
        $this->assertSame(['rejected', 'No receipt'], [$expense->fresh()->status, $expense->fresh()->review_note]);
        $this->post(route('accounts.categories.store'), ['name' => 'Generator repairs'])->assertRedirect();
        $this->assertTrue($this->inSchool($this->school, fn () => ExpenseCategory::where('name', 'Generator repairs')->exists()));
    }

    public function test_income_and_expenditure_and_the_cash_book(): void
    {
        $owner = $this->schoolUser($this->school, 'proprietor');
        $diesel = $this->category();
        $this->inSchool($this->school, function () use ($diesel) {
            $ada = Student::create(['admission_no' => 'A1', 'first_name' => 'Ada', 'last_name' => 'Obi', 'gender' => 'female', 'status' => 'active']);
            Payment::create(['student_id' => $ada->id, 'amount_kobo' => 15_000_000, 'method' => 'transfer', 'status' => 'successful', 'reference' => 'T1', 'receipt_no' => 'R1', 'paid_at' => '2026-11-03 09:00']);
            Payment::create(['student_id' => $ada->id, 'amount_kobo' => 99_000_000, 'method' => 'cash', 'status' => 'pending_approval', 'reference' => 'T2', 'paid_at' => '2026-11-04 09:00']);
            Expense::create(['expense_category_id' => $diesel->id, 'spent_on' => '2026-11-05', 'amount_kobo' => 2_000_000, 'payee' => 'Total', 'method' => 'cash', 'status' => 'approved']);
            Expense::create(['expense_category_id' => $diesel->id, 'spent_on' => '2026-11-06', 'amount_kobo' => 77_000_000, 'payee' => 'Pending', 'method' => 'cash']);
            PayrollRun::create(['month' => '2026-11-01', 'status' => 'paid', 'gross_kobo' => 10_000_000, 'net_kobo' => 9_000_000, 'deductions_kobo' => 1_000_000, 'paid_at' => '2026-11-28 12:00']);
        });

        $this->onSchool($this->school)->actingAs($owner)->get(route('dashboard'))->assertSee('Accounts');
        $this->get(route('accounts.statement', ['from' => '2026-11-01', 'to' => '2026-11-30']))->assertOk()
            ->assertSeeInOrder(['School fees', '₦150,000', 'Total income', 'Salaries (payroll)', '₦100,000', 'Diesel and power', '₦20,000', 'Surplus', '₦30,000'])
            ->assertSee('1 expense waiting for approval')->assertDontSee('₦990,000');

        $this->get(route('accounts.cashbook', ['from' => '2026-11-01', 'to' => '2026-11-30']))->assertOk()->assertSeeInOrder(['Fee payment R1', '₦150,000', 'Total', '₦130,000', 'Payroll Nov 2026', '₦30,000']);
        $csv = $this->get(route('accounts.export', ['from' => '2026-11-01', 'to' => '2026-11-30']))->assertOk()->streamedContent();
        $this->assertStringContainsString('2026-11-28,"Salaries (payroll)","Payroll Nov 2026",transfer,0,100000,30000', $csv);

        $this->get(route('accounts.statement', ['from' => '2026-12-01', 'to' => '2026-11-01']))->assertSessionHasErrors('to');
        $this->actingAs($this->schoolUser($this->school, 'principal'))->get(route('accounts.statement'))->assertForbidden();
        $this->actingAs($this->schoolUser($this->school, 'accountant'))->get(route('accounts.statement'))->assertOk();
    }
}
