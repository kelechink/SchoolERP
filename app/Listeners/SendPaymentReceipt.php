<?php

namespace App\Listeners;

use App\Events\PaymentReceived;
use App\Services\Fees\Balance;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\Templates;
use App\Support\Money;
use App\Support\Tenancy\CurrentSchool;

/** A short receipt to the parents by WhatsApp/SMS when a payment is confirmed. */
class SendPaymentReceipt
{
    public function __construct(private Messenger $messenger, private CurrentSchool $current) {}

    public function handle(PaymentReceived $event): void
    {
        $school = $this->current->get();
        if (! $school?->hasModule('communication')) {
            return;
        }
        $payment = $event->payment->loadMissing('student');
        $balance = Balance::forStudent($payment->student_id);

        $this->messenger->toGuardians($payment->student, Templates::render('receipt', [
            'amount' => Money::format($payment->amount_kobo), 'student' => $payment->student->first_name,
            'receipt' => $payment->receipt_no, 'balance' => $balance > 0 ? Money::format($balance) : 'nil', 'school' => $school->name,
        ]), 'receipt');
    }
}
