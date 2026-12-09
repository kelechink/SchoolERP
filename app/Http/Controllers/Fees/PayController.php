<?php

namespace App\Http\Controllers\Fees;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Fees\PaymentRecorder;
use App\Services\Payments\Paystack;
use App\Support\Money;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Public pay link for one invoice (signed URL, no login), sent to parents by
 * WhatsApp or SMS. Parents may pay part of the balance.
 */
class PayController extends Controller
{
    public static function link(Invoice $invoice): string
    {
        return URL::signedRoute('pay.show', ['invoice' => $invoice]);
    }

    public function show(Invoice $invoice): View
    {
        $invoice->load(['lines', 'student', 'term.academicSession']);

        return view('fees.pay', ['invoice' => $invoice, 'balance' => $invoice->status === 'open' ? $invoice->balanceKobo() : 0]);
    }

    public function start(Request $request, Invoice $invoice, Paystack $paystack, CurrentSchool $current): RedirectResponse
    {
        abort_unless($current->get()->hasModule('online_payments'), 404);
        $invoice->load('lines', 'student');
        $balance = $invoice->status === 'open' ? $invoice->balanceKobo() : 0;
        abort_if($balance <= 0, 422, 'Nothing is owed on this invoice.');

        $data = $request->validate(['amount' => ['required', 'string'], 'email' => ['nullable', 'email', 'max:150']]);
        $amount = Money::toKobo($data['amount']);
        if ($amount < 10_000 || $amount > $balance) {
            return back()->withErrors(['amount' => 'Enter between ₦100 and '.Money::format($balance).'.']);
        }

        $school = $current->get();
        $reference = 'FE-'.Str::upper(Str::ulid());
        $email = ($data['email'] ?? null) ?: ($invoice->student->guardians()->whereNotNull('email')->value('email') ?: $school->email);

        $payment = Payment::create([
            'student_id' => $invoice->student_id, 'invoice_id' => $invoice->id, 'amount_kobo' => $amount, 'unallocated_kobo' => 0,
            'method' => 'paystack', 'status' => 'initiated', 'reference' => $reference, 'payer_email' => $email,
        ]);

        try {
            $init = $paystack->initialize($email, $amount, $reference, route('pay.callback'),
                ['school' => $school->slug, 'invoice' => $invoice->number, 'student' => $invoice->student->admission_no],
                $school->setting('paystack_subaccount'));
        } catch (\RuntimeException $e) {
            $payment->update(['status' => 'failed']);
            report($e);

            return back()->with('error', 'Online payment is not available right now. Please try again shortly.');
        }

        return redirect()->away($init['authorization_url']);
    }

    /** Paystack sends the parent back here; we verify with Paystack rather than trusting the query string. */
    public function callback(Request $request, Paystack $paystack, PaymentRecorder $recorder): View
    {
        $reference = (string) $request->query('reference', '');
        $payment = Payment::where('reference', $reference)->first();
        abort_if($payment === null, 404);

        if (! $payment->isSuccessful()) {
            try {
                $data = $paystack->verify($reference);
                if (($data['status'] ?? null) === 'success') {
                    $payment = $recorder->confirmOnline($reference, (int) $data['amount'], $data);
                }
            } catch (\RuntimeException $e) {
                report($e);
            }
        }

        return view('fees.paid', ['payment' => $payment->load('student')]);
    }
}
