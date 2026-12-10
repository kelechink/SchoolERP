<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\Staff;
use App\Models\StaffLoan;
use App\Models\StaffPay;
use App\Services\Payroll\Payroll;
use App\Support\Money;
use App\Support\Tenancy\CurrentSchool;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollController extends Controller
{
    public function __construct(private Payroll $payroll, private CurrentSchool $current) {}

    public function index(): View
    {
        $runs = PayrollRun::withCount('payslips')->latest('month')->limit(24)->get();
        $next = $runs->first()?->month->copy()->addMonth() ?? now(config('figureedu.timezone'))->startOfMonth();

        return view('payroll.index', [
            'runs' => $runs,
            'next' => $next,
            'onPayroll' => StaffPay::where('basic_kobo', '>', 0)->whereHas('staff', fn ($q) => $q->where('status', 'active'))->count(),
            'noSalary' => Staff::active()->whereDoesntHave('pay', fn ($q) => $q->where('basic_kobo', '>', 0))->count(),
        ]);
    }

    public function prepare(Request $request): RedirectResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        try {
            $run = $this->payroll->prepare(Carbon::createFromFormat('Y-m-d', $data['month'].'-01'), $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['month' => $e->getMessage()]);
        }

        return redirect()->route('payroll.show', $run)->with('status', 'Payroll calculated for '.$run->payslips()->count().' staff. Check it, then ask the proprietor to approve it.');
    }

    public function show(PayrollRun $run): View
    {
        $run->load(['payslips' => fn ($q) => $q->with('staff.department'), 'preparer', 'approver']);
        $income = Payment::where('status', 'successful')
            ->whereBetween('paid_at', [$run->month->copy()->startOfMonth(), $run->month->copy()->endOfMonth()->endOfDay()])->sum('amount_kobo');

        return view('payroll.run', [
            'run' => $run,
            'slips' => $run->payslips->sortBy(fn ($s) => $s->staff->last_name)->values(),
            'byKind' => $run->payslips->flatMap(fn ($s) => $s->deductions ?? [])->groupBy('kind')->map->sum('kobo'),
            'income' => (int) $income,
        ]);
    }

    public function approve(Request $request, PayrollRun $run): RedirectResponse
    {
        $this->payroll->approve($run, $request->user());

        return back()->with('status', 'Payroll approved. The bursar can now pay it and download the bank schedule.');
    }

    public function reopen(Request $request, PayrollRun $run): RedirectResponse
    {
        $this->payroll->reopen($run, $request->user());

        return back()->with('status', 'Payroll returned to draft. Recalculate it after making changes, then approve it again.');
    }

    public function paid(Request $request, PayrollRun $run): RedirectResponse
    {
        try {
            $this->payroll->markPaid($run, $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['run' => $e->getMessage()]);
        }

        return back()->with('status', 'Marked paid. Loan balances are updated and staff have been told their payslips are ready.');
    }

    /** CSV for the bank's bulk payment upload. Needs approval and permission to see bank details. */
    public function bankSchedule(PayrollRun $run): StreamedResponse
    {
        abort_unless(in_array($run->status, ['approved', 'paid'], true), 403, 'Approve the payroll first.');
        $slips = $run->payslips()->with('staff.pay')->get()->sortBy(fn ($s) => $s->staff->last_name);
        activity()->performedOn($run)->event('bank_schedule')->log('Downloaded the bank schedule for '.$run->label());

        return response()->streamDownload(function () use ($slips, $run) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Staff no.', 'Name', 'Bank', 'Account number', 'Account name', 'Amount (NGN)', 'Narration']);
            foreach ($slips as $s) {
                $pay = $s->staff->pay;
                fputcsv($out, [$s->staff->staff_no, $s->staff->fullName(), $pay?->bank_name, $pay?->account_number ? "\t".$pay->account_number : '', $pay?->account_name,
                    number_format(max(0, $s->net_kobo) / 100, 2, '.', ''), 'Salary '.$run->label()]);
            }
            fclose($out);
        }, 'bank-schedule-'.$run->month->format('Y-m').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function payslip(Request $request, Payslip $payslip): Response
    {
        $isMine = $payslip->staff->user_id === $request->user()->id;
        abort_unless($isMine || $request->user()->can('payroll.manage') || $request->user()->can('payroll.approve'), 403);
        abort_if($isMine && $payslip->run->status !== 'paid' && ! $request->user()->can('payroll.manage'), 404);

        return Pdf::loadView('pdf.payslip', ['slip' => $payslip->load('run', 'staff.department'), 'school' => $this->current->get()])
            ->stream('payslip-'.$payslip->run->month->format('Y-m').'.pdf');
    }

    /** Staff self-service: own payslips from paid runs only. */
    public function mine(Request $request): View
    {
        $me = Staff::where('user_id', $request->user()->id)->first();

        return view('payroll.mine', [
            'slips' => $me ? Payslip::with('run')->where('staff_id', $me->id)->whereHas('run', fn ($q) => $q->where('status', 'paid'))->latest('id')->get() : collect(),
            'loans' => $me ? StaffLoan::where('staff_id', $me->id)->latest('id')->get() : collect(),
        ]);
    }

    public function salaries(): View
    {
        return view('payroll.salaries', [
            'staff' => Staff::active()->with(['pay', 'department'])->orderBy('last_name')->get(),
        ]);
    }

    public function editSalary(Staff $staff): View
    {
        return view('payroll.salary', ['member' => $staff, 'pay' => $staff->pay ?? new StaffPay(['pension' => true, 'paye' => true])]);
    }

    public function updateSalary(Request $request, Staff $staff): RedirectResponse
    {
        $data = $request->validate([
            'basic' => ['required', 'string', 'max:20'],
            'allowances' => ['array', 'max:10'],
            'allowances.*.name' => ['nullable', 'string', 'max:40'],
            'allowances.*.amount' => ['nullable', 'string', 'max:20'],
            'pension' => ['boolean'], 'paye' => ['boolean'],
            'bank_name' => ['nullable', 'string', 'max:60'],
            'account_number' => ['nullable', 'digits:10'],
            'account_name' => ['nullable', 'string', 'max:100'],
        ]);
        $values = [
            'basic_kobo' => Money::toKobo($data['basic']),
            'allowances' => collect($data['allowances'] ?? [])->filter(fn ($a) => filled($a['name'] ?? null) && Money::toKobo($a['amount'] ?? 0) > 0)
                ->map(fn ($a) => ['name' => $a['name'], 'kobo' => Money::toKobo($a['amount'])])->values()->all(),
            'pension' => $request->boolean('pension'), 'paye' => $request->boolean('paye'),
        ];
        if ($request->user()->can('staff.bank')) {
            $values += ['bank_name' => $data['bank_name'] ?? null, 'account_number' => $data['account_number'] ?? null, 'account_name' => $data['account_name'] ?? null];
        }
        $pay = StaffPay::updateOrCreate(['staff_id' => $staff->id], $values);
        activity()->performedOn($staff)->event('salary_changed')->withProperties(['gross_kobo' => $pay->grossKobo()])->log('Changed the salary of '.$staff->fullName());

        return redirect()->route('payroll.salaries')->with('status', 'Salary saved for '.$staff->fullName().': '.Money::format($pay->grossKobo()).' a month before deductions.');
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'late_deduction' => ['required', 'string', 'max:12'],
            'deduct_absence' => ['boolean'],
            'pension_percent' => ['required', 'numeric', 'between:0,20'],
        ]);
        $school = $this->current->get();
        $school->putSettings(['payroll' => [
            'late_deduction_kobo' => Money::toKobo($data['late_deduction']),
            'deduct_absence' => $request->boolean('deduct_absence'),
            'pension_percent' => (float) $data['pension_percent'],
        ]]);

        return back()->with('status', 'Deduction rules saved. They apply from the next payroll you calculate.');
    }

    public function loans(): View
    {
        return view('payroll.loans', [
            'loans' => StaffLoan::with('staff')->orderByRaw("status = 'active' desc")->latest('id')->get(),
            'staff' => Staff::active()->orderBy('last_name')->get()->mapWithKeys(fn ($s) => [$s->id => $s->fullName()]),
        ]);
    }

    public function storeLoan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'staff_id' => ['required', Rule::exists('staff', 'id')->where('school_id', $this->current->id())],
            'kind' => ['required', Rule::in(array_keys(StaffLoan::KINDS))],
            'amount' => ['required', 'string', 'max:20'],
            'monthly' => ['required', 'string', 'max:20'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        $amount = Money::toKobo($data['amount']);
        $monthly = min($amount, Money::toKobo($data['monthly']));
        if ($amount <= 0 || $monthly <= 0) {
            return back()->withErrors(['amount' => 'Enter the amount and how much to recover each month.'])->withInput();
        }
        StaffLoan::create(['staff_id' => $data['staff_id'], 'kind' => $data['kind'], 'amount_kobo' => $amount, 'monthly_kobo' => $monthly,
            'balance_kobo' => $amount, 'note' => $data['note'] ?? null, 'created_by' => $request->user()->id]);

        return back()->with('status', StaffLoan::KINDS[$data['kind']].' recorded. It will be recovered from the next payroll.');
    }

    public function clearLoan(StaffLoan $loan): RedirectResponse
    {
        $loan->update(['status' => 'cleared', 'balance_kobo' => 0]);
        activity()->performedOn($loan)->event('loan_cleared')->log('Marked a '.$loan->kind.' for '.$loan->staff->fullName().' as cleared');

        return back()->with('status', 'Marked as cleared.');
    }
}
