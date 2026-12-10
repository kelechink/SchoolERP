<?php

namespace App\Services\Payroll;

use App\Models\LeaveRequest;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\StaffLoan;
use App\Models\User;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\Templates;
use App\Support\Money;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Monthly payroll: the bursar prepares a draft run, the proprietor approves
 * it, then it is marked paid (loan balances recovered, payslips sent).
 * A run cannot be paid without approval.
 */
class Payroll
{
    public function __construct(private CurrentSchool $current, private Messenger $messenger) {}

    /** Create or recalculate the draft run for a month. */
    public function prepare(Carbon $month, User $by): PayrollRun
    {
        $month = $month->copy()->startOfMonth();

        return DB::transaction(function () use ($month, $by) {
            $run = PayrollRun::firstOrCreate(['month' => $month->toDateString()], ['prepared_by' => $by->id, 'status' => 'draft']);
            if ($run->status !== 'draft') {
                throw new RuntimeException('The '.$run->label().' payroll has already been approved. It cannot be recalculated.');
            }
            $run->payslips()->delete();
            foreach ($this->payable($month) as $staff) {
                $run->payslips()->create(['staff_id' => $staff->id] + $this->calculate($staff, $month));
            }
            $this->total($run->fill(['prepared_by' => $by->id]));

            return $run;
        });
    }

    /** Staff on the payroll for the month: a salary set, started by month end, not gone before it began. */
    public function payable(Carbon $month)
    {
        $end = $month->copy()->endOfMonth();

        return Staff::with(['pay', 'loans' => fn ($q) => $q->where('status', 'active')])
            ->whereHas('pay', fn ($q) => $q->where('basic_kobo', '>', 0))
            ->where(fn ($q) => $q->whereNull('started_on')->orWhereDate('started_on', '<=', $end))
            ->where(fn ($q) => $q->where('status', 'active')->orWhereDate('exited_on', '>=', $month))
            ->orderBy('last_name')->get();
    }

    /** @return array<string, mixed> payslip columns */
    public function calculate(Staff $staff, Carbon $month): array
    {
        $school = $this->current->get();
        $pay = $staff->pay;
        $gross = $pay->grossKobo();
        $deductions = [];

        // Absence and lateness from the staff attendance sheet; approved leave is not an absence.
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $records = StaffAttendance::where('staff_id', $staff->id)->whereBetween('date', [$start->toDateString(), $end->toDateString()])->get();
        $leaveDays = LeaveRequest::where('staff_id', $staff->id)->where('status', 'approved')
            ->whereDate('starts_on', '<=', $end)->whereDate('ends_on', '>=', $start)->get()
            ->flatMap(fn ($l) => collect(Carbon::parse(max($l->starts_on, $start))->daysUntil(min($l->ends_on, $end)))->map->toDateString());
        $absent = $records->where('status', 'absent')->reject(fn ($r) => $leaveDays->contains($r->date->toDateString()))->count();
        $late = $records->where('status', 'late')->count();

        if ($absent && $school->setting('payroll.deduct_absence', true)) {
            $workingDays = max(1, $start->diffInWeekdays($end->copy()->addDay()));
            $deductions[] = ['name' => "Absence ({$absent} ".str('day')->plural($absent).')', 'kobo' => (int) round($gross / $workingDays * $absent), 'kind' => 'absence'];
        }
        $perLate = (int) $school->setting('payroll.late_deduction_kobo', 0);
        if ($late && $perLate) {
            $deductions[] = ['name' => "Lateness ({$late} ".str('day')->plural($late).')', 'kobo' => $late * $perLate, 'kind' => 'lateness'];
        }

        $pension = $pay->pension ? (int) round($gross * $school->setting('payroll.pension_percent', 8) / 100) : 0;
        if ($pension) {
            $deductions[] = ['name' => 'Pension ('.$school->setting('payroll.pension_percent', 8).'%)', 'kobo' => $pension, 'kind' => 'pension'];
        }
        if ($pay->paye && ($tax = $this->monthlyPaye($gross - $pension))) {
            $deductions[] = ['name' => 'PAYE tax', 'kobo' => $tax, 'kind' => 'paye'];
        }

        // Loans and advances last, and never more than what is left.
        $left = $gross - array_sum(array_column($deductions, 'kobo'));
        foreach ($staff->loans as $loan) {
            $take = max(0, min($loan->dueKobo(), $left));
            if ($take) {
                $deductions[] = ['name' => StaffLoan::KINDS[$loan->kind].($loan->note ? ': '.$loan->note : ''), 'kobo' => $take, 'kind' => 'loan', 'loan_id' => $loan->id];
                $left -= $take;
            }
        }

        $total = array_sum(array_column($deductions, 'kobo'));

        return [
            'basic_kobo' => $pay->basic_kobo, 'allowances' => array_values($pay->allowances ?? []), 'gross_kobo' => $gross,
            'deductions' => $deductions, 'deductions_kobo' => $total, 'net_kobo' => $gross - $total,
            'days_late' => $late, 'days_absent' => $absent,
        ];
    }

    /**
     * Monthly PAYE from monthly taxable pay, on the annual bands in
     * config('figureedu.paye_bands'). A guide: schools should confirm with
     * their tax adviser.
     */
    public function monthlyPaye(int $monthlyTaxableKobo): int
    {
        $annual = max(0, $monthlyTaxableKobo * 12);
        $tax = 0;
        $floor = 0;
        foreach (config('figureedu.paye_bands') as [$upTo, $rate]) {
            if ($annual <= $floor) {
                break;
            }
            $slice = ($upTo === null ? $annual : min($annual, $upTo)) - $floor;
            $tax += $slice * $rate / 100;
            $floor = $upTo ?? $annual;
        }

        return (int) round($tax / 12);
    }

    public function approve(PayrollRun $run, User $by): void
    {
        abort_unless($run->status === 'draft', 422, 'Only a draft payroll can be approved.');
        abort_if($run->payslips()->doesntExist(), 422, 'There is nobody on this payroll.');
        $run->update(['status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now()]);
        activity()->performedOn($run)->causedBy($by)->event('payroll_approved')->log('Approved the '.$run->label().' payroll: '.Money::format($run->net_kobo).' net');
    }

    /** Return an approved run to draft, e.g. to fix a salary. */
    public function reopen(PayrollRun $run, User $by): void
    {
        abort_unless($run->status === 'approved', 422);
        $run->update(['status' => 'draft', 'approved_by' => null, 'approved_at' => null]);
        activity()->performedOn($run)->causedBy($by)->event('payroll_reopened')->log('Reopened the '.$run->label().' payroll');
    }

    public function markPaid(PayrollRun $run, User $by): void
    {
        if ($run->status !== 'approved') {
            throw new RuntimeException('The payroll must be approved by the proprietor before it is paid.');
        }
        DB::transaction(function () use ($run, $by) {
            foreach ($run->payslips as $slip) {
                foreach (collect($slip->deductions)->where('kind', 'loan') as $d) {
                    $loan = StaffLoan::find($d['loan_id']);
                    if ($loan) {
                        $balance = max(0, $loan->balance_kobo - $d['kobo']);
                        $loan->update(['balance_kobo' => $balance, 'status' => $balance === 0 ? 'cleared' : 'active']);
                    }
                }
            }
            $run->update(['status' => 'paid', 'paid_by' => $by->id, 'paid_at' => now()]);
        });
        activity()->performedOn($run)->causedBy($by)->event('payroll_paid')->log('Marked the '.$run->label().' payroll paid');
        $this->sendPayslips($run);
    }

    /** Tell each staff member their payslip is ready (WhatsApp first, SMS fallback). */
    public function sendPayslips(PayrollRun $run): int
    {
        $sent = 0;
        foreach ($run->payslips()->with('staff')->whereNull('sent_at')->get() as $slip) {
            if (! $slip->staff->phone) {
                continue;
            }
            $this->messenger->send($slip->staff->phone, Templates::render('payslip_ready', [
                'name' => $slip->staff->first_name, 'month' => $run->label(), 'net' => Money::format($slip->net_kobo),
                'link' => route('payslips.mine'), 'school' => $this->current->get()->name,
            ]), 'payslip');
            $slip->update(['sent_at' => now()]);
            $sent++;
        }

        return $sent;
    }

    private function total(PayrollRun $run): void
    {
        $run->forceFill([
            'gross_kobo' => $run->payslips()->sum('gross_kobo'),
            'deductions_kobo' => $run->payslips()->sum('deductions_kobo'),
            'net_kobo' => $run->payslips()->sum('net_kobo'),
        ])->save();
    }
}
