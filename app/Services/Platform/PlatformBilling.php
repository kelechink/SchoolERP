<?php

namespace App\Services\Platform;

use App\Models\Bus;
use App\Models\PlatformInvoice;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Services\Messaging\Messenger;
use App\Services\Results\ReportCardData;
use App\Support\Money;
use App\Support\Tenancy\CurrentSchool;
use App\Support\Tenancy\SchoolScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Figuraid's term invoices to schools: active students x the plan's price,
 * less the founding-school discount. Unpaid invoices get reminders and,
 * 30 days past due, put the school in read-only mode; paying lifts it.
 */
class PlatformBilling
{
    public function __construct(private CurrentSchool $current) {}

    public function activeStudents(School $school): int
    {
        return Student::withoutGlobalScope(SchoolScope::class)->where(['school_id' => $school->id, 'status' => 'active'])->count();
    }

    /** Draft figures for one school, without saving. */
    public function quote(School $school): array
    {
        $students = $this->activeStudents($school);
        $price = (int) config('figureedu.plans.'.$school->plan.'.price_per_student_kobo', 0);
        $gross = $students * $price;
        $percent = $school->is_founding ? (int) config('figureedu.billing.founding_discount_percent') : 0;

        // Campuses of a group are priced on the combined count.
        $groupCount = null;
        if ($school->school_group_id) {
            $groupCount = Student::withoutGlobalScope(SchoolScope::class)->where('status', 'active')
                ->whereIn('school_id', School::where('school_group_id', $school->school_group_id)->select('id'))->count();
            $percent += $this->groupDiscountPercent($groupCount);
        }
        $discount = intdiv($gross * min($percent, 100), 100);

        // Add-ons are charged in full (the founding discount is on the plan only).
        $addons = [];
        if ($school->hasModule('bus_tracking')) {
            $buses = Bus::withoutGlobalScope(SchoolScope::class)->where(['school_id' => $school->id, 'is_active' => true])->count();
            $buses && $addons[] = ['name' => 'Bus tracking', 'quantity' => $buses, 'unit_kobo' => (int) config('figureedu.billing.bus_per_term_kobo')];
        }
        $addonsKobo = (int) collect($addons)->sum(fn ($a) => $a['quantity'] * $a['unit_kobo']);

        return ['student_count' => $students, 'group_student_count' => $groupCount, 'price_per_student_kobo' => $price, 'discount_kobo' => $discount,
            'addons_kobo' => $addonsKobo, 'addons' => $addons ?: null, 'amount_kobo' => $gross - $discount + $addonsKobo];
    }

    /** Volume discount for a group, from the combined student count. */
    public function groupDiscountPercent(int $combined): int
    {
        $tiers = (array) config('figureedu.billing.group_discount_tiers', []);
        krsort($tiers);
        foreach ($tiers as $min => $percent) {
            if ($combined >= (int) $min) {
                return (int) $percent;
            }
        }

        return 0;
    }

    /** Invoice every active or read-only school for a period, once each. Returns invoices created. */
    public function generate(string $period, ?Carbon $dueOn = null): int
    {
        $dueOn ??= today()->addDays(config('figureedu.billing.due_days'));
        $created = 0;
        foreach (School::whereIn('status', [School::STATUS_ACTIVE, School::STATUS_READ_ONLY])->orderBy('id')->get() as $school) {
            if (PlatformInvoice::where(['school_id' => $school->id, 'period' => $period])->exists()) {
                continue;
            }
            $quote = $this->quote($school);
            if ($quote['amount_kobo'] <= 0) {
                continue;
            }
            DB::transaction(function () use ($school, $period, $dueOn, $quote) {
                PlatformInvoice::create($quote + ['school_id' => $school->id, 'number' => $this->nextNumber(), 'period' => $period, 'due_on' => $dueOn]);
            });
            $created++;
        }

        return $created;
    }

    private function nextNumber(): string
    {
        $prefix = 'FE/'.now()->year.'/';
        $last = PlatformInvoice::where('number', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('number')->value('number');

        return $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 5, '0', STR_PAD_LEFT);
    }

    public function markPaid(PlatformInvoice $invoice, ?string $reference = null): void
    {
        DB::transaction(function () use ($invoice, $reference) {
            $invoice = PlatformInvoice::lockForUpdate()->findOrFail($invoice->id);
            if ($invoice->status === 'paid') {
                return;
            }
            $invoice->update(['status' => 'paid', 'paid_at' => now(), 'payment_reference' => $reference ?? $invoice->payment_reference]);
            activity()->performedOn($invoice->school)->event('platform_invoice_paid')->log('Platform invoice '.$invoice->number.' paid');
            $this->reactivate($invoice->school);
        });
    }

    /** Lift read-only mode once nothing is badly overdue. */
    public function reactivate(School $school): void
    {
        if ($school->status === School::STATUS_READ_ONLY && ! $this->badlyOverdue($school)->exists()) {
            $school->update(['status' => School::STATUS_ACTIVE]);
            activity()->performedOn($school)->event('reactivated')->log('School reactivated after payment');
        }
    }

    private function badlyOverdue(School $school)
    {
        return PlatformInvoice::where(['school_id' => $school->id, 'status' => 'unpaid'])
            ->whereDate('due_on', '<', today()->subDays(config('figureedu.billing.read_only_after_days')));
    }

    /** Daily: read-only for long-overdue schools, and reminders. Returns [read_only, reminded]. */
    public function enforce(Messenger $messenger): array
    {
        $readOnly = 0;
        $reminded = 0;
        $every = (int) config('figureedu.billing.reminder_every_days');

        $unpaid = PlatformInvoice::with('school')->where('status', 'unpaid')->get();
        foreach ($unpaid as $invoice) {
            $school = $invoice->school;
            if ($school->status === School::STATUS_ACTIVE && $this->badlyOverdue($school)->exists()) {
                $school->update(['status' => School::STATUS_READ_ONLY]);
                activity()->performedOn($school)->event('read_only')->log('Read-only: platform invoice '.$invoice->number.' unpaid');
                $readOnly++;
            }
            $dueSoon = $invoice->due_on->lte(today()->addDays(3));
            if ($dueSoon && (! $invoice->reminded_at || $invoice->reminded_at->lte(now()->subDays($every)))) {
                $this->current->run($school, function () use ($messenger, $invoice, $school) {
                    $phones = User::role('proprietor')->whereNotNull('phone')->pluck('phone');
                    $when = $invoice->due_on->isPast() ? 'was due on '.$invoice->due_on->format('j M') : 'is due on '.$invoice->due_on->format('j M');
                    foreach ($phones as $phone) {
                        $messenger->send($phone, "FigureEdu invoice {$invoice->number} for {$school->name} (".Money::format($invoice->amount_kobo).") {$when}. Pay here: ".ReportCardData::schoolUrl($school, route('billing.index', [], false)), 'platform_billing', ['channel' => 'sms']);
                    }
                });
                $invoice->update(['reminded_at' => now()]);
                $reminded++;
            }
        }

        return [$readOnly, $reminded];
    }
}
