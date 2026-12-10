<?php

namespace Database\Seeders;

use App\Models\Appraisal;
use App\Models\Staff;
use App\Models\StaffLoan;
use App\Models\StaffPay;
use App\Models\StaffQuery;
use App\Models\Term;
use App\Models\User;
use App\Services\Payroll\Payroll;
use App\Services\Payroll\StaffIndicators;
use Illuminate\Database\Seeder;

/**
 * Salaries and bank details for every demo staff member, two loans, last
 * month's payroll paid and this month's waiting for approval, two shared
 * appraisals, a query and a commendation.
 */
class PayrollDemoSeeder extends Seeder
{
    public function run(): void
    {
        $banks = ['Zenith Bank', 'GTBank', 'Access Bank', 'First Bank', 'UBA', 'Fidelity Bank', 'Opay'];
        $basic = fn (Staff $s) => match (true) {
            str_contains(strtolower($s->job_title ?? ''), 'principal') => 45_000_000,
            str_contains(strtolower($s->job_title ?? ''), 'bursar'), str_contains(strtolower($s->job_title ?? ''), 'manager') => 30_000_000,
            str_contains(strtolower($s->job_title ?? ''), 'driver'), str_contains(strtolower($s->job_title ?? ''), 'escort'), str_contains(strtolower($s->job_title ?? ''), 'security') => 7_000_000,
            default => 13_000_000 + ($s->id % 5) * 1_000_000,
        };
        foreach (Staff::active()->orderBy('id')->get() as $i => $s) {
            $b = $basic($s);
            StaffPay::updateOrCreate(['staff_id' => $s->id], [
                'basic_kobo' => $b,
                'allowances' => [['name' => 'Housing', 'kobo' => (int) round($b * 0.25 / 100_000) * 100_000], ['name' => 'Transport', 'kobo' => 1_500_000]],
                'pension' => true, 'paye' => true,
                'bank_name' => $banks[$i % count($banks)], 'account_number' => str_pad((string) (1_000_000_000 + $s->id * 7_919), 10, '0', STR_PAD_LEFT),
                'account_name' => strtoupper($s->first_name.' '.$s->last_name),
            ]);
        }
        $teachers = Staff::active()->whereHas('assignments')->whereNotNull('user_id')->orderBy('id')->take(3)->get();
        $bursar = User::where('email', 'bursar@demo.test')->first();
        $proprietor = User::where('email', 'proprietor@demo.test')->first();
        foreach ($teachers->take(2) as $n => $t) {
            StaffLoan::create(['staff_id' => $t->id, 'kind' => $n ? 'advance' : 'loan', 'amount_kobo' => $n ? 5_000_000 : 20_000_000,
                'monthly_kobo' => $n ? 2_500_000 : 2_500_000, 'balance_kobo' => $n ? 5_000_000 : 20_000_000, 'note' => $n ? 'School fees for own child' : 'Rent', 'created_by' => $bursar->id]);
        }

        // Last month paid (without messaging anyone), this month waiting for the proprietor.
        $payroll = app(Payroll::class);
        $last = now(config('figureedu.timezone'))->subMonthNoOverflow()->startOfMonth();
        $run = $payroll->prepare($last, $bursar);
        $payroll->approve($run, $proprietor);
        $run->update(['status' => 'paid', 'paid_by' => $bursar->id, 'paid_at' => $last->copy()->endOfMonth()->subDays(2)]);
        $run->payslips()->update(['sent_at' => $run->paid_at]);
        $payroll->prepare($last->copy()->addMonth(), $bursar);

        $term = Term::current();
        $principal = User::where('email', 'principal@demo.test')->first();
        foreach ($teachers->take(2) as $n => $t) {
            Appraisal::create(['staff_id' => $t->id, 'term_id' => $term->id, 'appraiser_id' => $principal->id,
                'indicators' => app(StaffIndicators::class)->for($t, $term),
                'ratings' => ['knowledge' => 5, 'planning' => 4 - $n, 'delivery' => 4, 'assessment' => 4, 'punctuality' => 3 + $n, 'conduct' => 5, 'parents' => 4],
                'overall' => $n ? 4.1 : 4.1, 'strengths' => 'Explains clearly and keeps the class engaged.', 'improvements' => 'Submit lesson notes by Friday each week.',
                'status' => $n ? 'acknowledged' : 'shared', 'shared_at' => now()->subDays(5), 'acknowledged_at' => $n ? now()->subDays(3) : null,
                'staff_comment' => $n ? 'Thank you. I will plan earlier.' : null]);
        }
        if ($t = $teachers->get(2)) {
            StaffQuery::create(['staff_id' => $t->id, 'kind' => 'query', 'subject' => 'First CA scores entered late', 'details' => 'Please explain in writing why the first CA scores for your classes were entered after the deadline.', 'issued_by' => $principal->id]);
            StaffQuery::create(['staff_id' => $teachers->first()->id, 'kind' => 'commendation', 'subject' => 'Inter-house sports', 'details' => 'Thank you for organising an excellent inter-house sports day.', 'issued_by' => $principal->id]);
        }
    }
}
