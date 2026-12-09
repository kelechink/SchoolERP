<?php

namespace App\Services\Fees;

use App\Events\PaymentReceived;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The one place a payment becomes money on a student's account. Manual
 * payments need a second person (payments.approve, not the recorder) when
 * the recorder cannot approve or the amount is at or over the school's
 * threshold. Online confirmations are idempotent: the same reference
 * confirmed twice changes nothing the second time.
 */
class PaymentRecorder
{
    public function __construct(private PaymentAllocator $allocator, private CurrentSchool $current) {}

    public function recordManual(User $user, Student $student, array $data, ?UploadedFile $evidence = null): Payment
    {
        abort_unless($user->can('payments.record'), 403);
        abort_unless(in_array($data['method'], Payment::MANUAL_METHODS, true), 422);

        $threshold = (int) $this->current->get()->setting('manual_payment_approval_threshold_kobo');
        $needsApproval = ! $user->can('payments.approve') || $data['amount_kobo'] >= $threshold;

        $payment = Payment::create([
            'student_id' => $student->id,
            'invoice_id' => $data['invoice_id'] ?? null,
            'amount_kobo' => $data['amount_kobo'],
            'unallocated_kobo' => $data['amount_kobo'],
            'method' => $data['method'],
            'status' => 'pending_approval',
            'reference' => 'MAN-'.Str::upper(Str::ulid()),
            'payer_name' => $data['payer_name'] ?? null,
            'note' => $data['note'] ?? null,
            'paid_at' => $data['paid_at'] ?? now(),
            'recorded_by' => $user->id,
        ]);

        if ($evidence) {
            $payment->update(['evidence_path' => $evidence->store('schools/'.$payment->school_id.'/payments', 'local')]);
        }

        if (! $needsApproval) {
            $this->markSuccessful($payment, $user);
        }

        return $payment->refresh();
    }

    public function approve(User $user, Payment $payment): Payment
    {
        abort_unless($user->can('payments.approve'), 403);
        abort_if($payment->recorded_by === $user->id, 403, 'Someone other than the person who recorded this payment must approve it.');
        abort_unless($payment->status === 'pending_approval', 422, 'This payment is not waiting for approval.');

        return $this->markSuccessful($payment, $user);
    }

    public function reject(User $user, Payment $payment, string $reason): Payment
    {
        abort_unless($user->can('payments.approve'), 403);
        abort_unless($payment->status === 'pending_approval', 422, 'This payment is not waiting for approval.');

        $payment->update(['status' => 'rejected', 'rejection_reason' => $reason, 'approved_by' => $user->id, 'approved_at' => now()]);

        return $payment;
    }

    /**
     * Confirm an online payment (pay link or dedicated account). Creates the
     * payment if it is new (dedicated account transfers), never twice.
     */
    public function confirmOnline(string $reference, int $amountKobo, array $gatewayData, ?Student $student = null, string $method = 'paystack'): ?Payment
    {
        return DB::transaction(function () use ($reference, $amountKobo, $gatewayData, $student, $method) {
            $payment = Payment::where('reference', $reference)->lockForUpdate()->first();

            if ($payment === null) {
                if ($student === null) {
                    return null;
                }
                $payment = Payment::create([
                    'student_id' => $student->id, 'amount_kobo' => $amountKobo, 'unallocated_kobo' => $amountKobo,
                    'method' => $method, 'status' => 'initiated', 'reference' => $reference,
                ]);
            }

            if ($payment->isSuccessful()) {
                return $payment; // already confirmed: idempotent
            }

            // Paystack's amount is what was actually paid.
            $payment->fill([
                'amount_kobo' => $amountKobo, 'unallocated_kobo' => $amountKobo,
                'payer_email' => $gatewayData['customer']['email'] ?? $payment->payer_email,
                'gateway_data' => array_intersect_key($gatewayData, array_flip(['id', 'reference', 'amount', 'channel', 'paid_at', 'fees', 'authorization', 'customer'])),
                'paid_at' => isset($gatewayData['paid_at']) ? Carbon::parse($gatewayData['paid_at']) : now(),
            ])->save();

            return $this->markSuccessful($payment, null);
        });
    }

    private function markSuccessful(Payment $payment, ?User $approver): Payment
    {
        return DB::transaction(function () use ($payment, $approver) {
            $payment->update([
                'status' => 'successful',
                'receipt_no' => $payment->receipt_no ?? Sequence::next(Payment::class, 'receipt_no', 'RCP'),
                'approved_by' => $approver?->id ?? $payment->approved_by,
                'approved_at' => $approver ? now() : $payment->approved_at,
            ]);

            $this->allocator->allocate($payment);
            PaymentReceived::dispatch($payment->refresh());

            return $payment;
        });
    }
}
