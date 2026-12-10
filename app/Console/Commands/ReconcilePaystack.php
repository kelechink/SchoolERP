<?php

namespace App\Console\Commands;

use App\Models\Payment;
use App\Models\School;
use App\Services\Fees\PaymentRecorder;
use App\Services\Payments\Paystack;
use App\Support\Tenancy\CurrentSchool;
use App\Support\Tenancy\SchoolScope;
use Illuminate\Console\Command;

/** Daily safety net: ask Paystack about payments we started but never heard back on. */
class ReconcilePaystack extends Command
{
    protected $signature = 'figureedu:paystack-reconcile {--days=3}';

    protected $description = 'Re-check initiated Paystack payments in case a webhook was missed';

    public function handle(Paystack $paystack, PaymentRecorder $recorder, CurrentSchool $current): int
    {
        $found = 0;
        $payments = Payment::withoutGlobalScope(SchoolScope::class)->where(['status' => 'initiated', 'method' => 'paystack'])
            ->whereBetween('created_at', [now()->subDays((int) $this->option('days')), now()->subMinutes(30)])->get();

        foreach ($payments as $payment) {
            try {
                $data = $paystack->verify($payment->reference);
            } catch (\RuntimeException $e) {
                continue;
            }
            if (($data['status'] ?? null) === 'success') {
                $current->run(School::findOrFail($payment->school_id), fn () => $recorder->confirmOnline($payment->reference, (int) $data['amount'], $data));
                $found++;
            } elseif (in_array($data['status'] ?? null, ['failed', 'abandoned'], true) && $payment->created_at->lt(now()->subDay())) {
                Payment::withoutGlobalScope(SchoolScope::class)->whereKey($payment->id)->update(['status' => 'failed']);
            }
        }
        $this->info("Checked {$payments->count()} payments, confirmed {$found}.");

        return self::SUCCESS;
    }
}
