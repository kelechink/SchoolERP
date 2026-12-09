<?php

namespace App\Services\Fees;

use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use Illuminate\Support\Facades\DB;

/**
 * Spreads a payment's unallocated amount over the student's open invoice
 * lines, oldest first: oldest term, then the invoice's line order (fee item
 * priority). Whatever is left stays on the payment as credit and is used by
 * the next invoice.
 */
class PaymentAllocator
{
    public function allocate(Payment $payment): void
    {
        if (! $payment->isSuccessful() || $payment->unallocated_kobo <= 0) {
            return;
        }

        DB::transaction(function () use ($payment) {
            $payment = Payment::lockForUpdate()->findOrFail($payment->id);
            $remaining = $payment->unallocated_kobo;

            $lines = InvoiceLine::query()
                ->join('invoices', 'invoices.id', '=', 'invoice_lines.invoice_id')
                ->join('terms', 'terms.id', '=', 'invoices.term_id')
                ->where('invoices.student_id', $payment->student_id)
                ->where('invoices.status', 'open')
                ->orderBy('terms.starts_on')->orderBy('invoices.id')
                ->orderBy('invoice_lines.sort')->orderBy('invoice_lines.id')
                ->select('invoice_lines.*')
                ->lockForUpdate()
                ->get();

            $touched = [];
            foreach ($lines as $line) {
                if ($remaining <= 0) {
                    break;
                }
                $due = $line->balanceKobo();
                if ($due <= 0) {
                    continue;
                }
                $amount = min($due, $remaining);
                $line->increment('paid_kobo', $amount);
                PaymentAllocation::create(['payment_id' => $payment->id, 'invoice_line_id' => $line->id, 'amount_kobo' => $amount]);
                $remaining -= $amount;
                $touched[$line->invoice_id] = true;
            }

            $payment->update(['unallocated_kobo' => $remaining]);

            Invoice::whereIn('id', array_keys($touched))->get()->each->settle();
        });
    }

    /** Use any credit the student has (e.g. after a new invoice is raised). */
    public function applyCredit(int $studentId): void
    {
        Payment::where(['student_id' => $studentId, 'status' => 'successful'])
            ->where('unallocated_kobo', '>', 0)->orderBy('paid_at')->orderBy('id')
            ->get()->each(fn (Payment $p) => $this->allocate($p));
    }
}
