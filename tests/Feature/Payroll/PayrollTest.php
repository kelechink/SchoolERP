<?php

namespace Tests\Feature\Payroll;

use App\Models\LeaveRequest;
use App\Models\Message;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\School;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\StaffLoan;
use App\Models\StaffPay;
use App\Models\User;
use App\Services\Payroll\Payroll;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PayrollTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $proprietor;

    private User $bursar;

    private User $teacherUser;

    private Staff $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->travelTo(now()->setDate(2026, 11, 3)->setTime(10, 0));
        $this->school = $this->createSchool(['plan' => 'complete']);
        $this->proprietor = $this->schoolUser($this->school, 'proprietor');
        $this->bursar = $this->schoolUser($this->school, 'bursar');
        $this->teacherUser = $this->schoolUser($this->school, 'subject_teacher');
        $this->teacher = $this->inSchool($this->school, fn () => Staff::create(['staff_no' => 'T1', 'first_name' => 'Ngozi', 'last_name' => 'Eze', 'phone' => '08031112222', 'started_on' => '2025-01-06']));
        $this->inSchool($this->school, fn () => $this->teacher->user()->associate($this->teacherUser)->save());
    }

    private function setSalary(): void
    {
        $this->onSchool($this->school)->actingAs($this->bursar)->put(route('payroll.salary.update', $this->teacher), [
            'basic' => '150,000', 'allowances' => [['name' => 'Housing', 'amount' => '50000'], ['name' => '', 'amount' => '']],
            'pension' => '1', 'paye' => '1', 'bank_name' => 'Zenith Bank', 'account_number' => '0123456789', 'account_name' => 'NGOZI EZE',
        ])->assertRedirect(route('payroll.salaries'));
    }

    public function test_the_monthly_payroll_is_calculated_approved_paid_and_sent(): void
    {
        $this->setSalary();
        $this->inSchool($this->school, function () {
            // Bank details are encrypted at rest.
            $this->assertNotSame('0123456789', DB::table('staff_pay')->value('account_number'));
            $this->assertSame('0123456789', StaffPay::first()->account_number);
            // October: two days late, two absences, one of them covered by approved leave.
            foreach (['2026-10-05' => 'late', '2026-10-06' => 'late', '2026-10-07' => 'absent', '2026-10-15' => 'absent', '2026-10-08' => 'present'] as $date => $status) {
                StaffAttendance::create(['staff_id' => $this->teacher->id, 'date' => $date, 'status' => $status]);
            }
            LeaveRequest::create(['staff_id' => $this->teacher->id, 'type' => 'sick', 'starts_on' => '2026-10-15', 'ends_on' => '2026-10-16', 'status' => 'approved']);
            StaffLoan::create(['staff_id' => $this->teacher->id, 'kind' => 'advance', 'amount_kobo' => 3_000_000, 'monthly_kobo' => 1_000_000, 'balance_kobo' => 3_000_000]);
            // Someone who left in September is not paid in October.
            $gone = Staff::create(['staff_no' => 'X1', 'first_name' => 'Gone', 'last_name' => 'Away', 'status' => 'exited', 'exited_on' => '2026-09-30']);
            StaffPay::create(['staff_id' => $gone->id, 'basic_kobo' => 10_000_000]);
        });

        $this->post(route('payroll.prepare'), ['month' => '2026-10'])->assertSessionHasNoErrors()->assertRedirect();
        $slip = $this->inSchool($this->school, fn () => Payslip::sole());
        $this->assertSame(20_000_000, $slip->gross_kobo);
        $d = collect($slip->deductions)->pluck('kobo', 'kind');
        $this->assertSame(1_600_000, $d['pension']);          // 8% of ₦200,000
        $this->assertSame(1_760_000, $d['paye']);             // (₦2,208,000 − ₦800,000) × 15% ÷ 12
        $this->assertSame(100_000, $d['lateness']);           // 2 × ₦500
        $this->assertSame(909_091, $d['absence']);            // 1 of 22 working days
        $this->assertSame(1_000_000, $d['loan']);
        $this->assertSame(20_000_000 - 5_369_091, $slip->net_kobo);
        $this->assertSame([2, 1], [$slip->days_late, $slip->days_absent]);

        // Not paid, and no bank schedule, without the proprietor's approval.
        $run = $this->inSchool($this->school, fn () => PayrollRun::sole());
        $this->post(route('payroll.approve', $run))->assertForbidden();
        $this->post(route('payroll.paid', $run))->assertSessionHasErrors('run');
        $this->get(route('payroll.bank', $run))->assertForbidden();
        $this->get(route('payroll.show', $run))->assertOk()->assertSee('₦146,309.09');

        $this->actingAs($this->proprietor)->post(route('payroll.approve', $run))->assertRedirect();
        $csv = $this->actingAs($this->bursar)->get(route('payroll.bank', $run))->assertOk()->streamedContent();
        $this->assertStringContainsString('0123456789', $csv);
        $this->assertStringContainsString('146309.09', $csv);
        // Can't recalculate an approved run.
        $this->post(route('payroll.prepare'), ['month' => '2026-10'])->assertSessionHasErrors('month');

        $this->post(route('payroll.paid', $run))->assertRedirect();
        $this->inSchool($this->school, function () {
            $this->assertSame(2_000_000, StaffLoan::sole()->balance_kobo);
            $this->assertSame('paid', PayrollRun::sole()->status);
            $this->assertStringContainsString('₦146,309.09', Message::where('kind', 'payslip')->sole()->body);
        });

        // Staff see only their own payslips.
        $this->actingAs($this->teacherUser)->get(route('payslips.mine'))->assertOk()->assertSee('October 2026')->assertSee('₦20,000.00 left');
        $this->get(route('payslips.show', $slip))->assertOk()->assertHeader('content-type', 'application/pdf');
        $other = $this->schoolUser($this->school, 'subject_teacher');
        $this->actingAs($other)->get(route('payslips.show', $slip))->assertForbidden();
        $this->get(route('payroll.index'))->assertForbidden();
    }

    public function test_bank_details_need_the_bank_permission(): void
    {
        $this->setSalary();
        $accountant = $this->schoolUser($this->school, 'finance_manager');
        $this->actingAs($accountant)->get(route('payroll.salaries'))->assertOk()->assertSee('******6789');
        // Remove staff.bank: the column and the fields disappear, and posted bank details are ignored.
        $this->inSchool($this->school, fn () => $accountant->roles->first()->revokePermissionTo('staff.bank'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($accountant->fresh())->get(route('payroll.salaries'))->assertOk()->assertDontSee('6789');
        $this->get(route('payroll.salary.edit', $this->teacher))->assertDontSee('Account number');
        $this->put(route('payroll.salary.update', $this->teacher), ['basic' => '160000', 'account_number' => '9999999999'])->assertRedirect();
        $this->assertSame('0123456789', $this->inSchool($this->school, fn () => StaffPay::first()->account_number));
    }

    public function test_paye_follows_the_bands(): void
    {
        $p = app(Payroll::class);
        $this->assertSame(0, $p->monthlyPaye(6_000_000));                 // ₦720k a year: under ₦800k
        // ₦500,000 a month = ₦6m a year: 15% of 2.2m + 18% of 3m = 330k + 540k = 870k → 72,500 a month.
        $this->assertSame(7_250_000, $p->monthlyPaye(50_000_000));
    }
}
